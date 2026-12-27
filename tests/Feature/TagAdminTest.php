<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use App\Services\TagAnalytics;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagAdminTest extends TestCase
{
    use DatabaseTransactions;

    private function user(string $role): User
    {
        $n = Str::lower(Str::random(8));

        return User::forceCreate(['uuid' => Str::uuid(), 'name' => "U $n", 'username' => "u$n", 'email' => "u$n@example.com", 'password' => bcrypt('secret-pass-123'), 'role' => $role, 'email_verified_at' => now()]);
    }

    private function tag(): Tag
    {
        $n = Str::lower(Str::random(8));

        return Tag::create(['slug' => "t-$n", 'name_en' => "T$n"]);
    }

    private function publish(User $author, Tag $tag, int $daysAgo, string $status = 'published'): void
    {
        $post = Post::forceCreate(['uuid' => Str::uuid(), 'title' => Str::random(12), 'slug' => Str::random(16), 'body' => 'x', 'author_id' => $author->id, 'status' => $status, 'published_at' => now()->subDays($daysAgo)]);
        $post->tags()->attach($tag->id);
    }

    public function test_report_compares_this_period_with_the_one_before(): void
    {
        $author = $this->user('author');
        $tag = $this->tag();
        $base = app(TagAnalytics::class)->report(7);

        foreach ([0, 1, 6] as $days) $this->publish($author, $tag, $days);
        $this->publish($author, $tag, 9);
        $this->publish($author, $tag, 1, 'draft');

        $report = app(TagAnalytics::class)->report(7);
        $this->assertSame($base['uses'] + 3, $report['uses']);
        $this->assertSame($base['uses_before'] + 1, $report['uses_before']);
        $this->assertCount(7, $report['daily']);
        $this->assertSame(4, (int) app(TagAnalytics::class)->totals()[$tag->id]);
    }

    public function test_both_screens_load_and_show_actions(): void
    {
        $admin = $this->user('admin');
        $tag = $this->tag();
        $this->publish($admin, $tag, 0);

        $this->actingAs($admin)->get('/admin/tags')->assertOk()->assertSee('Trending')->assertSee('Delete selected');
        $this->actingAs($admin)->get('/admin/tags?days=30')->assertOk();
        $this->actingAs($admin)->get('/admin/hashtags')->assertOk()->assertSee('Trending')->assertSee('value="delete"', false);
    }

    public function test_rename_keeps_the_link_and_refuses_duplicates(): void
    {
        $admin = $this->user('admin');
        [$one, $two] = [$this->tag(), $this->tag()];

        $this->actingAs($admin)->patch("/admin/tags/{$one->id}", ['name_en' => $two->name_en])->assertSessionHas('error');
        $this->actingAs($admin)->patch("/admin/hashtags/{$one->id}", ['name_en' => '#Renamed' . $one->id])->assertSessionHas('success');

        $this->assertSame('Renamed' . $one->id, $one->fresh()->name_en);
        $this->assertSame($one->slug, $one->fresh()->slug);
    }

    public function test_delete_one_and_many(): void
    {
        $admin = $this->user('admin');
        [$a, $b, $c] = [$this->tag(), $this->tag(), $this->tag()];
        $this->publish($admin, $a, 0);

        $this->actingAs($admin)->delete("/admin/tags/{$c->id}")->assertSessionHas('success');
        $this->actingAs($admin)->post('/admin/tags/bulk-delete', ['ids' => [$a->id, $b->id]])->assertSessionHas('success', '2 tags deleted.');

        $this->assertSame(0, Tag::whereIn('id', [$a->id, $b->id, $c->id])->count());
    }

    public function test_ordinary_members_cannot_change_tags(): void
    {
        $member = $this->user('author');
        $tag = $this->tag();

        $this->actingAs($member)->post('/admin/tags/bulk-delete', ['ids' => [$tag->id]])->assertStatus(403);
        $this->actingAs($member)->patch("/admin/hashtags/{$tag->id}", ['name_en' => 'Nope'])->assertStatus(403);
        $this->assertNotNull($tag->fresh());
    }
}
