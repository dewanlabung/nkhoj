<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\QnA\Models\Question;
use App\Domains\Recipes\Models\Recipe;
use App\Models\Blog\Post;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Widget::resolveTrendingNow() pools post/recipe/question by raw view count, so
 * whichever type naturally gets more traffic can crowd out every slot. The fix
 * (diversifyTrending): each present type's single best item is guaranteed a
 * slot, and the list is still shown sorted by views.
 */
class TrendingNowDiversityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function author(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    private function category(): int
    {
        return Category::firstOrCreate(['slug' => 'life'], ['name_en' => 'Life'])->id;
    }

    private function makePost(string $title, int $views): Post
    {
        return Post::create([
            'uuid' => Str::uuid(), 'author_id' => $this->author()->id, 'category_id' => $this->category(),
            'slug' => 's-' . Str::random(8), 'title' => $title, 'body' => [['type' => 'paragraph', 'content' => 'x']],
            'status' => 'published', 'published_at' => now(), 'view_count' => $views,
        ]);
    }

    private function recipe(string $title, int $views): Recipe
    {
        $recipe = Recipe::create([
            'uuid' => Str::uuid(), 'user_id' => $this->author()->id, 'category_id' => $this->category(),
            'slug' => 'r-' . Str::random(8), 'title' => $title, 'is_published' => true,
        ]);
        return tap($recipe)->forceFill(['views_count' => $views])->save() ? $recipe->fresh() : $recipe;
    }

    private function question(string $title, int $views): Question
    {
        return Question::create([
            'user_id' => $this->author()->id, 'category_id' => $this->category(),
            'slug' => 'q-' . Str::random(8), 'title' => $title, 'content' => 'x',
            'status' => 'open', 'is_private' => false, 'views_count' => $views,
        ]);
    }

    private function widget(): Widget
    {
        return Widget::create([
            'type' => 'trending_now', 'title' => 'Trending', 'where_to_display' => 'sidebar', 'is_active' => true,
            'config' => ['post_types' => ['post', 'recipe', 'question'], 'window_hours' => 720, 'limit' => 5],
        ]);
    }

    public function test_a_lone_low_viewed_question_is_not_crowded_out_by_high_viewed_recipes(): void
    {
        foreach (range(1, 10) as $i) {
            $this->recipe("Recipe {$i}", 1000 - $i);
        }
        $question = $this->question('The only question', 3);

        $result = $this->widget()->resolveTrendingNow();

        $this->assertCount(5, $result);
        $this->assertTrue($result->contains(fn ($i) => $i['type'] === 'question' && $i['title'] === $question->title));
    }

    public function test_the_result_is_still_sorted_by_views_for_display(): void
    {
        $this->recipe('Top recipe', 500);
        $this->recipe('Mid recipe', 200);
        $this->question('Low question', 5);

        $result = $this->widget()->resolveTrendingNow();
        $views = $result->pluck('views')->all();

        $this->assertSame($views, collect($views)->sortDesc()->values()->all());
    }

    public function test_a_single_represented_type_behaves_like_a_plain_view_count_sort(): void
    {
        foreach (range(1, 8) as $i) {
            $this->makePost("Post {$i}", $i * 10);
        }

        $result = $this->widget()->resolveTrendingNow(['post']);

        $this->assertSame([80, 70, 60, 50, 40], $result->pluck('views')->all());
    }

    public function test_more_represented_types_than_the_limit_still_fills_every_slot(): void
    {
        $this->makePost('Post', 900);
        $this->recipe('Recipe', 800);
        $this->question('Question', 700);
        Widget::query()->delete();
        $widget = Widget::create([
            'type' => 'trending_now', 'title' => 'Trending', 'where_to_display' => 'sidebar', 'is_active' => true,
            'config' => ['post_types' => ['post', 'recipe', 'question'], 'window_hours' => 720, 'limit' => 2],
        ]);

        $result = $widget->resolveTrendingNow();

        $this->assertCount(2, $result);
        $this->assertSame([900, 800], $result->pluck('views')->all());
    }
}
