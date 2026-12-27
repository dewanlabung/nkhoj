<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Post;
use App\Domains\Blog\Models\TopicActivityLog;
use App\Domains\QnA\Models\Question;
use App\Models\UserEngagement\User;
use App\Services\Hashtags;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class LifeInKoreaContentSeedTest extends TestCase
{
    use RefreshDatabase;

    private const SLUGS = [
        'thrifty-living-tricks', 'grocery-shopping', 'everyday-korean-phrases', 'buying-a-car',
        'visa-upgrade-paths', 'gov24-e-government-services', 'eps-worker-rights', 'local-government-services',
        'housing-jeonse-wolse', 'healthcare-nhis', 'banking-remittances', 'year-end-tax-settlement',
        'driving-license-conversion', 'legal-aid',
    ];

    /**
     * The seed migration needs an author to exist, same as the earlier sample-articles
     * seed migration. RefreshDatabase runs migrations before any user exists in a fresh
     * test database, so the migration is a no-op the first time — create an admin, then
     * run the migration's up() by hand so the rest of these tests see real content.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $name = Str::random(8);
        User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->migration()->up();
    }

    private function migration(): object
    {
        return require database_path('migrations/2027_01_08_000000_seed_life_in_korea_content.php');
    }

    public function test_each_topic_got_a_published_article_filed_to_it_by_rule(): void
    {
        foreach (self::SLUGS as $slug) {
            $topic = Category::where('slug', $slug)->firstOrFail();
            $post = Post::where('slug', "life-in-korea-{$slug}")->firstOrFail();

            $this->assertSame('published', $post->status);
            $this->assertNotEmpty($post->title);
            $this->assertIsArray($post->body, "Article for [{$slug}] should decode to a block array, not a raw/double-encoded JSON string (the bug that made posts/show.blade.php print the raw JSON on the page).");
            $this->assertNotEmpty($post->body);
            foreach ($post->body as $block) {
                $this->assertSame('paragraph', $block['type']);
                $this->assertNotEmpty($block['content']);
            }
            $this->assertSame($topic->id, $post->category_id, "Article for [{$slug}] should have been auto-filed to its topic by the hashtag rule, not left topicless.");

            $this->assertTrue(
                TopicActivityLog::where('post_id', $post->id)->where('source', 'rule')->where('new_category_id', $topic->id)->exists(),
                "Expected a rule-sourced activity log entry for the [{$slug}] article."
            );
        }
    }

    public function test_each_topic_got_an_open_question(): void
    {
        foreach (self::SLUGS as $slug) {
            $topic = Category::where('slug', $slug)->firstOrFail();
            $question = Question::where('slug', 'like', "life-in-korea-{$slug}-%")->firstOrFail();

            $this->assertSame('open', $question->status);
            $this->assertSame($topic->id, $question->category_id);
            $this->assertNotEmpty($question->title);
            $this->assertNotEmpty($question->content);
        }
    }

    public function test_running_the_migration_twice_does_not_duplicate_content(): void
    {
        $countBefore = Post::where('slug', 'like', 'life-in-korea-%')->count();

        $this->migration()->up();

        $this->assertSame($countBefore, Post::where('slug', 'like', 'life-in-korea-%')->count());
    }

    public function test_an_existing_topicless_post_matching_a_new_rule_gets_filed_by_the_backfill_sweep(): void
    {
        $author = User::first();

        $oldPost = Post::create([
            'uuid'         => (string) Str::uuid(),
            'author_id'    => $author->id,
            'category_id'  => null,
            'slug'         => 'an-old-post-about-insurance',
            'title'        => 'Random title with no obvious topic',
            'excerpt'      => 'Just some excerpt text.',
            'status'       => 'published',
            'post_format'  => 'article',
            'published_at' => now(),
        ]);
        $oldPost->tags()->attach(Hashtags::findOrCreate('nhis')->id);

        $migration = $this->migration();
        $method = new \ReflectionMethod($migration, 'fileExistingPostsAgainstTheseTopics');
        $method->setAccessible(true);
        $topicIds = Category::whereIn('slug', self::SLUGS)->pluck('id')->all();
        $method->invoke($migration, $topicIds);

        $oldPost->refresh();
        $nhisTopic = Category::where('slug', 'healthcare-nhis')->first();
        $this->assertSame($nhisTopic->id, $oldPost->category_id);
    }

    public function test_the_repair_migration_fixes_double_encoded_bodies_without_touching_already_correct_ones(): void
    {
        $blocks = [['type' => 'paragraph', 'content' => 'Some text.']];

        $post = Post::where('slug', 'like', 'life-in-korea-%')->first();
        \Illuminate\Support\Facades\DB::table('posts')->where('id', $post->id)
            ->update(['body' => json_encode(json_encode($blocks))]); // reproduce the double-encoding bug

        $already = Post::where('slug', 'like', 'life-in-korea-%')->where('id', '!=', $post->id)->first();
        $alreadyCorrectRaw = \Illuminate\Support\Facades\DB::table('posts')->where('id', $already->id)->value('body');

        $repair = require database_path('migrations/2027_01_09_000000_fix_life_in_korea_post_body_double_encoding.php');
        $repair->up();

        $post->refresh();
        $this->assertSame($blocks, $post->body);

        $this->assertSame(
            $alreadyCorrectRaw,
            \Illuminate\Support\Facades\DB::table('posts')->where('id', $already->id)->value('body'),
            'An already single-encoded body should be left untouched by the repair migration.'
        );
    }
}
