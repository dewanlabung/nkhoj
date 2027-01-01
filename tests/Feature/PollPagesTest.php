<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Poll;
use App\Models\Core\Widget;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Tests\TestCase;

class PollPagesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function user(string $role = 'author'): User
    {
        return User::forceCreate(['uuid' => Str::uuid(), 'name' => $role, 'username' => $role . Str::random(8),
            'email' => Str::random(10) . '@example.com', 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function poll(User $author, string $audience = 'public', ?string $question = null): Poll
    {
        $poll = Poll::create(['author_id' => $author->id, 'question' => $question ?? 'Q ' . Str::random(8), 'audience' => $audience]);
        $poll->options()->create(['text' => 'A', 'votes_count' => 0]);
        $poll->options()->create(['text' => 'B', 'votes_count' => 0]);

        return $poll;
    }

    public function test_private_polls_are_hidden_everywhere_from_others(): void
    {
        $owner = $this->user();
        $public = $this->poll($owner);
        $private = $this->poll($owner, 'only_me');

        $this->get('/polls')->assertOk()->assertSee($public->question)->assertDontSee($private->question);
        $this->get("/polls/{$public->id}")->assertOk()->assertSee('Share link')->assertDontSee('Edit privacy');
        $this->get("/polls/{$private->id}")->assertNotFound();
        $this->getJson("/polls/{$private->id}/results")->assertNotFound();
        $this->postJson("/polls/{$private->id}/vote", ['option_id' => $private->options()->value('id')])->assertNotFound();
        $this->assertNotContains($private->id, collect($this->getJson('/api/v1/polls')->assertOk()->json('data'))->pluck('id'));
        $this->assertNull((new Widget(['type' => 'voting_poll', 'config' => ['poll_mode' => 'chosen', 'poll_id' => $private->id]]))->poll());
        $this->actingAs($this->user())->postJson('/bookmarks/toggle', ['type' => 'poll', 'id' => $private->id])->assertNotFound();

        $this->actingAs($owner)->get("/polls/{$private->id}")->assertOk()->assertSee('Edit privacy');
    }

    public function test_only_the_author_or_an_admin_can_change_a_poll(): void
    {
        $owner = $this->user();
        $poll = $this->poll($owner);
        [$a, $b] = $poll->options()->orderBy('id')->pluck('id')->all();
        $input = ['question' => 'New question', 'audience' => 'friends', 'options' => [$a => 'Yes', $b => ''], 'new_options' => ['No']];

        $other = $this->user();
        $this->actingAs($other)->get("/polls/{$poll->id}/edit")->assertForbidden();
        $this->actingAs($other)->put("/polls/{$poll->id}", $input)->assertForbidden();
        $this->actingAs($other)->patch("/polls/{$poll->id}/privacy", ['audience' => 'only_me'])->assertForbidden();
        $this->actingAs($other)->delete("/polls/{$poll->id}")->assertForbidden();

        $this->actingAs($owner)->get("/polls/{$poll->id}/edit")->assertOk();
        $this->actingAs($owner)->put("/polls/{$poll->id}", $input)->assertSessionHasNoErrors();
        $this->assertSame(['New question', 'friends'], [$poll->fresh()->question, $poll->fresh()->audience]);
        $this->assertSame(['Yes', 'No'], $poll->options()->orderBy('id')->pluck('text')->all());
        $this->actingAs($owner)->put("/polls/{$poll->id}", ['question' => 'x', 'audience' => 'public'])->assertSessionHasErrors('options');

        $this->actingAs($this->user('admin'))->delete("/polls/{$poll->id}")->assertRedirect('/polls');
        $this->assertNull(Poll::find($poll->id));
    }

    public function test_voting_from_the_page(): void
    {
        $poll = $this->poll($this->user());
        $option = $poll->options()->value('id');
        $this->get("/polls/{$poll->id}")->assertOk()->assertSee('View results')->assertSee('type="radio"', false);

        // Without scripts the reader goes back to the page rather than to raw data.
        $this->from("/polls/{$poll->id}")->post("/polls/{$poll->id}/vote", ['option_id' => $option])->assertRedirect("/polls/{$poll->id}");

        $reader = $this->user();
        $this->actingAs($reader)->postJson("/polls/{$poll->id}/vote", ['option_id' => $option])->assertOk();
        $this->actingAs($reader)->postJson("/polls/{$poll->id}/vote", ['option_id' => $option])
            ->assertStatus(422)->assertJson(['voted' => true, 'error' => 'Already voted.'])->assertJsonStructure(['results', 'total']);
        $this->actingAs($reader)->get("/polls/{$poll->id}")->assertSee("voted: true", false);
    }

    public function test_saving_and_the_sidebar_widget(): void
    {
        $admin = $this->user('admin');
        $poll = $this->poll($admin, 'public', 'Widget poll question');
        $this->poll($admin, 'public', 'Newer poll question');

        $reader = $this->user();
        $this->actingAs($reader)->postJson('/bookmarks/toggle', ['type' => 'poll', 'id' => $poll->id])->assertJson(['saved' => true]);
        $this->actingAs($reader)->get('/bookmarks')->assertOk()->assertSee('Widget poll question');

        $this->actingAs($admin)->post('/admin/widgets', ['type' => 'voting_poll', 'title' => 'Vote now', 'where_to_display' => 'sidebar',
            'config' => ['poll_mode' => 'chosen', 'poll_id' => $poll->id]])->assertSessionHasNoErrors();
        $this->assertSame($poll->id, Widget::where('title', 'Vote now')->first()->config['poll_id']);
        $this->actingAs($admin)->get('/admin/widgets')->assertOk()->assertSee('Which poll');
        // A page that uses the shared side bars.
        $this->actingAs($reader)->get('/bookmarks')->assertSee('Vote now');
    }

    public function test_a_poll_code_on_its_own_line_shows_the_poll(): void
    {
        $admin = $this->user('admin');
        $poll = $this->poll($admin, 'public', 'Shortcode poll question');
        $topic = \App\Models\Blog\Category::query()->value('id')
            ?? \App\Models\Blog\Category::forceCreate(['name_en' => 'T', 'slug' => 't-' . Str::random(6)])->id;
        $this->actingAs($admin)->post('/posts', ['title' => 'With a poll ' . Str::random(5), 'category_id' => $topic,
            'body' => "Read this.\n\n[poll:{$poll->id}]", 'status' => 'published', 'visibility' => 'public'])->assertSessionHasNoErrors();
        $post = \App\Models\Blog\Post::where('author_id', $admin->id)->latest('id')->first();

        $this->get("/posts/{$post->slug}")->assertOk()->assertSee('Shortcode poll question')->assertDontSee("[poll:{$poll->id}]");
    }
}
