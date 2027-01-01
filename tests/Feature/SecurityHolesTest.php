<?php

namespace Tests\Feature;

use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class SecurityHolesTest extends TestCase
{
    use RefreshDatabase;

    private function user(array $extra = []): User
    {
        $name = Str::random(8);
        $user = User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'author',
        ]);

        return tap($user)->forceFill($extra)->save() ? $user : $user;
    }

    private function post_(User $author, array $extra = []): Post
    {
        $category = DB::table('categories')->value('id') ?? DB::table('categories')->insertGetId(['slug' => 'life', 'name_en' => 'Life']);

        return Post::create($extra + [
            'uuid' => Str::uuid(), 'author_id' => $author->id, 'category_id' => $category, 'slug' => 's-' . Str::random(8),
            'title' => 'Title ' . Str::random(5), 'body' => [['type' => 'paragraph', 'content' => 'words']],
            'status' => 'published', 'published_at' => now(),
        ]);
    }

    public function test_a_guest_name_cannot_break_into_the_page_script(): void
    {
        $post = $this->post_($this->user());
        $post->comments()->create(['body' => 'hi', 'guest_name' => "x'+alert(1)+'", 'is_approved' => true]);

        $this->get("/posts/{$post->slug}")->assertOk()->assertDontSee("replyName = 'x&#039;+alert(1)", false);
    }

    public function test_the_public_feed_has_no_emails_and_no_private_posts(): void
    {
        $author = $this->user();
        $this->post_($author, ['title' => 'Open post']);
        $this->post_($author, ['title' => 'Secret post', 'audience' => 'only_me']);

        $this->get('/feed.xml')->assertOk()->assertSee('Open post')
            ->assertDontSee('Secret post')->assertDontSee($author->email);
    }

    public function test_a_script_file_cannot_be_uploaded_as_a_logo(): void
    {
        $admin = $this->user(['role' => 'admin']);

        $this->actingAs($admin)->post('/admin/settings/favicon', ['favicon' => UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>')])
            ->assertSessionHasErrors('favicon');
    }
}
