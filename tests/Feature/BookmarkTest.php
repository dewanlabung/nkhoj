<?php

namespace Tests\Feature;

use App\Models\Blog\Bookmark;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class BookmarkTest extends TestCase
{
    use DatabaseTransactions;

    private function user(): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => 'u', 'username' => 'u' . Str::random(8),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => 'admin', 'email_verified_at' => now()]);
    }

    public function test_a_saved_article_is_listed_and_can_be_removed_from_the_menu(): void
    {
        $user = $this->user();
        $topic = Category::query()->value('id') ?? Category::forceCreate(['name_en' => 'T', 'slug' => 't-' . Str::random(6)])->id;
        $title = 'Saved story ' . Str::random(6);
        $this->actingAs($user)->post('/posts', ['title' => $title, 'category_id' => $topic, 'body' => 'Words.', 'status' => 'published', 'visibility' => 'public']);
        $post = Post::where('author_id', $user->id)->firstOrFail();

        $this->actingAs($user)->postJson('/bookmarks/toggle', ['type' => 'post', 'id' => $post->id])->assertJson(['saved' => true]);
        foreach (['/bookmarks', '/bookmarks?type=post'] as $url) {
            $this->actingAs($user)->get($url)->assertOk()->assertSee($title);
        }
        // Someone else's article: listed while public, its title withheld once it is made private.
        $reader = $this->user();
        $this->actingAs($reader)->postJson('/bookmarks/toggle', ['type' => 'post', 'id' => $post->id])->assertJson(['saved' => true]);
        $this->actingAs($reader)->get('/bookmarks')->assertOk()->assertSee($title);
        $post->forceFill(['audience' => 'only_me'])->save();
        \Illuminate\Support\Facades\Cache::flush();
        $this->actingAs($reader)->get('/bookmarks?type=post')->assertOk()->assertDontSee($title)->assertSee('no longer available');
        $post->forceFill(['audience' => 'public'])->save();

        // The menu button exists as a button of its own, and knows the article is saved.
        $html = $this->actingAs($user)->get("/posts/{$post->slug}")->getContent();
        $this->assertMatchesRegularExpression('/x-data="[^"]*saved: true[^"]*"[^<>]*@click\.outside="[^"]*">\s*<button/s', $html);

        // A row saved under the old name is listed too, and one tap removes it.
        Bookmark::where('user_id', $user->id)->update(['bookmarkable_type' => 'App\Models\Post']);
        $this->actingAs($user)->get('/bookmarks?type=post')->assertSee($title);
        $this->actingAs($user)->postJson('/bookmarks/toggle', ['type' => 'post', 'id' => $post->id])->assertJson(['saved' => false]);
        $this->assertSame(0, Bookmark::where('user_id', $user->id)->count());
    }

    public function test_every_kind_of_saved_item_is_listed_together(): void
    {
        $user = $this->user();
        $mark = Str::random(6);
        $recipe = \App\Domains\Recipes\Models\Recipe::forceCreate(['uuid' => Str::uuid(), 'user_id' => $user->id, 'title' => "Recipe $mark", 'slug' => "r-$mark", 'body' => 'x', 'ingredients' => [], 'is_published' => true]);
        $event = \App\Domains\Events\Models\Event::forceCreate(['uuid' => Str::uuid(), 'user_id' => $user->id, 'title' => "Event $mark", 'slug' => "e-$mark", 'description' => 'x', 'starts_at' => now()->addDay()]);
        foreach (['recipe' => $recipe->id, 'event' => $event->id] as $type => $id) {
            $this->actingAs($user)->postJson('/bookmarks/toggle', ['type' => $type, 'id' => $id])->assertJson(['saved' => true]);
        }
        $this->actingAs($user)->get('/bookmarks')->assertOk()->assertSee("Recipe $mark")->assertSee("Event $mark");
    }

    public function test_a_saved_question_is_listed(): void
    {
        $user = $this->user();
        $question = \App\Models\QnA\Question::forceCreate(['user_id' => $user->id, 'title' => 'Saved question ' . Str::random(6), 'slug' => 'q-' . Str::random(8), 'content' => 'x', 'status' => 'open']);
        $this->actingAs($user)->postJson("/questions/{$question->id}/bookmark")->assertJson(['bookmarked' => true]);
        $this->actingAs($user)->get('/bookmarks?type=question')->assertOk()->assertSee($question->title);
        $this->actingAs($user)->postJson("/questions/{$question->id}/bookmark")->assertJson(['bookmarked' => false]);
    }
}
