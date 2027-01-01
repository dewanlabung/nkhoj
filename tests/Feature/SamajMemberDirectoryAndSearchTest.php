<?php

namespace Tests\Feature;

use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Models\SamajPost;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Member directory with visible roles, and the Samaj-scoped search box. */
class SamajMemberDirectoryAndSearchTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);
    }

    private function makeSamaj(User $owner): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', ['name' => 'Directory Group ' . Str::random(4), 'privacy' => 'public']);
        return Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
    }

    private function approveMember(Samaj $samaj, User $user): void
    {
        SamajMember::updateOrCreate(['samaj_id' => $samaj->id, 'user_id' => $user->id], ['status' => 'approved']);
    }

    public function test_member_directory_shows_owner_and_plain_member_roles(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $member = $this->user();
        $this->approveMember($samaj, $member);

        $this->actingAs($owner);
        $response = $this->get("/samaj/{$samaj->slug}");

        $response->assertOk();
        $response->assertSee('Owner');
        $response->assertSee($owner->name);
        $response->assertSee($member->name);
    }

    public function test_search_finds_a_matching_wall_post_but_not_unrelated_content(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Looking for a reliable mechanic near Ansan', 'status' => 'published']);
        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $samaj->id, 'user_id' => $owner->id, 'body' => 'Completely unrelated weather chat', 'status' => 'published']);

        $this->actingAs($owner);
        $response = $this->get("/samaj/{$samaj->slug}?q=mechanic");

        $response->assertOk();
        $response->assertSee('mechanic');
        $response->assertSee('Search results for');

        // Both posts are real Wall posts, so both render in the Wall tab's own feed
        // (all tabs share one DOM, switched client-side) — what matters is that the
        // *search results* themselves only hold the match.
        $results = $response->viewData('searchResults');
        $this->assertCount(1, $results);
        $this->assertStringContainsString('mechanic', $results->first()['title']);
    }

    public function test_search_excludes_a_module_that_is_turned_off(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);

        $this->actingAs($owner);
        $this->post('/ask-question', [
            'title'    => 'A very unique searchable question title',
            'content'  => 'Body text here.',
            'samaj_id' => $samaj->id,
            'agree'    => '1',
        ])->assertRedirect();

        // Disabled only after the question already exists, so the search itself is what's being tested.
        $samaj->update(['module_qna' => false]);

        $response = $this->get("/samaj/{$samaj->slug}?q=unique+searchable");

        $response->assertOk();
        $response->assertDontSee('A very unique searchable question title');
    }

    public function test_search_does_not_leak_content_from_another_samaj(): void
    {
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        $other = $this->makeSamaj($this->user());

        SamajPost::create(['uuid' => Str::uuid(), 'samaj_id' => $other->id, 'user_id' => $owner->id, 'body' => 'a very distinctive phrase xyzzy', 'status' => 'published']);

        $this->actingAs($owner);
        $response = $this->get("/samaj/{$samaj->slug}?q=xyzzy");

        $response->assertOk();
        $response->assertDontSee('a very distinctive phrase xyzzy');
    }
}
