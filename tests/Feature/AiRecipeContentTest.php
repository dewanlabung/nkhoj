<?php

namespace Tests\Feature;

use App\Domains\Recipes\Models\AiRecipeTopic;
use App\Domains\Recipes\Models\Recipe;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class AiRecipeContentTest extends TestCase
{
    use RefreshDatabase;

    private ?string $settingsBackup = null;
    private string $settingsPath;

    protected function setUp(): void
    {
        parent::setUp();
        $this->settingsPath = storage_path('app/site_settings.json');
        $this->settingsBackup = File::exists($this->settingsPath) ? File::get($this->settingsPath) : null;
    }

    protected function tearDown(): void
    {
        if ($this->settingsBackup === null) {
            File::delete($this->settingsPath);
        } else {
            File::put($this->settingsPath, $this->settingsBackup);
        }
        parent::tearDown();
    }

    private function admin(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);
    }

    private function reader(): User
    {
        $name = Str::random(8);
        return User::create([
            'uuid' => Str::uuid(), 'name' => $name, 'username' => $name,
            'email' => "$name@example.com", 'password' => bcrypt('secret-pass-1'), 'role' => 'reader',
        ]);
    }

    public function test_admin_can_add_a_recipe_topic_defaulting_to_nepali_and_weekly(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/ai-content/recipe-topics', [
            'keyword' => 'Nepali momo',
        ])->assertRedirect('/admin/ai-content?tab=recipes');

        $topic = AiRecipeTopic::where('keyword', 'Nepali momo')->firstOrFail();
        $this->assertSame('ne', $topic->language);
        $this->assertSame('weekly', $topic->frequency);
        $this->assertTrue($topic->is_active);
    }

    public function test_non_admin_cannot_add_toggle_or_delete_a_recipe_topic(): void
    {
        $reader = $this->reader();
        $topic = AiRecipeTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);

        $this->actingAs($reader)->post('/admin/ai-content/recipe-topics', ['keyword' => 'X'])->assertForbidden();
        $this->actingAs($reader)->post("/admin/ai-content/recipe-topics/{$topic->id}/toggle")->assertForbidden();
        $this->actingAs($reader)->delete("/admin/ai-content/recipe-topics/{$topic->id}")->assertForbidden();
        $this->assertDatabaseHas('ai_recipe_topics', ['id' => $topic->id, 'is_active' => true]);
    }

    public function test_toggle_flips_is_active(): void
    {
        $admin = $this->admin();
        $topic = AiRecipeTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);

        $this->actingAs($admin)->post("/admin/ai-content/recipe-topics/{$topic->id}/toggle")->assertRedirect();

        $this->assertFalse($topic->fresh()->is_active);
    }

    public function test_deleting_a_topic_does_not_delete_recipes_it_already_generated(): void
    {
        $admin = $this->admin();
        $topic = AiRecipeTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $recipe = Recipe::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $admin->id, 'title' => 'AI Recipe',
            'slug' => 'ai-recipe-' . Str::random(5), 'ai_recipe_topic_id' => $topic->id,
            'ingredients' => [['amount' => '1', 'item' => 'egg']], 'is_published' => false,
        ]);

        $this->actingAs($admin)->delete("/admin/ai-content/recipe-topics/{$topic->id}")->assertRedirect();

        $this->assertDatabaseHas('recipes', ['id' => $recipe->id]);
        $this->assertNull($recipe->fresh()->ai_recipe_topic_id);
    }

    public function test_admin_can_publish_a_draft_recipe(): void
    {
        $admin = $this->admin();
        $topic = AiRecipeTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $recipe = Recipe::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $admin->id, 'title' => 'AI Recipe',
            'slug' => 'ai-recipe-' . Str::random(5), 'ai_recipe_topic_id' => $topic->id,
            'ingredients' => [['amount' => '1', 'item' => 'egg']], 'is_published' => false,
        ]);

        $this->actingAs($admin)->post("/admin/ai-content/recipe-drafts/{$recipe->id}/publish")->assertRedirect();

        $this->assertTrue($recipe->fresh()->is_published);
    }

    public function test_admin_can_delete_a_draft_recipe(): void
    {
        $admin = $this->admin();
        $topic = AiRecipeTopic::create(['keyword' => 'Test', 'frequency' => 'weekly', 'is_active' => true]);
        $recipe = Recipe::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $admin->id, 'title' => 'AI Recipe',
            'slug' => 'ai-recipe-' . Str::random(5), 'ai_recipe_topic_id' => $topic->id,
            'ingredients' => [['amount' => '1', 'item' => 'egg']], 'is_published' => false,
        ]);

        $this->actingAs($admin)->delete("/admin/ai-content/recipe-drafts/{$recipe->id}")->assertRedirect();

        $this->assertDatabaseMissing('recipes', ['id' => $recipe->id]);
    }

    public function test_a_different_admin_can_review_and_edit_an_ai_draft_recipe(): void
    {
        $generatingAdmin = $this->admin();
        $reviewingAdmin = $this->admin();
        $recipe = Recipe::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $generatingAdmin->id, 'title' => 'AI Recipe',
            'slug' => 'ai-recipe-' . Str::random(5),
            'ingredients' => [['amount' => '1', 'item' => 'egg']], 'is_published' => false,
        ]);

        $this->actingAs($reviewingAdmin)->get("/recipe/{$recipe->id}/edit")->assertOk();

        $this->actingAs($reviewingAdmin)->put("/recipe/{$recipe->id}", [
            'title' => 'Edited Title', 'body' => 'new body',
        ])->assertRedirect();

        $this->assertSame('Edited Title', $recipe->fresh()->title);
    }

    public function test_a_non_owning_non_admin_still_cannot_edit_a_recipe(): void
    {
        $owner = $this->reader();
        $other = $this->reader();
        $recipe = Recipe::create([
            'uuid' => (string) Str::uuid(), 'user_id' => $owner->id, 'title' => 'Mine',
            'slug' => 'mine-' . Str::random(5), 'ingredients' => [['amount' => '1', 'item' => 'egg']], 'is_published' => true,
        ]);

        $this->actingAs($other)->get("/recipe/{$recipe->id}/edit")->assertForbidden();
    }

    public function test_ai_recipe_settings_save_enabled_flag_and_daily_limit(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post('/admin/ai-content/settings', [
            'ai_recipe_enabled' => '1',
            'ai_recipe_daily_limit' => '12',
        ])->assertRedirect('/admin/ai-content?tab=settings');

        $settings = app(\App\Services\SiteSettingsService::class)->get();
        $this->assertTrue($settings['ai_recipe_enabled']);
        $this->assertSame(12, $settings['ai_recipe_daily_limit']);
    }

    public function test_ai_content_page_shows_the_recipe_section(): void
    {
        $admin = $this->admin();
        AiRecipeTopic::create(['keyword' => 'Nepali momo', 'frequency' => 'weekly', 'is_active' => true]);

        $response = $this->actingAs($admin)->get('/admin/ai-content');

        $response->assertOk();
        $response->assertSee('Recipe Topics');
        $response->assertSee('Nepali momo');
    }

    public function test_generate_command_does_nothing_when_module_disabled(): void
    {
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_recipe_enabled' => false]);
        AiRecipeTopic::create(['keyword' => 'Nepali momo', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-recipes')->assertExitCode(0);

        $this->assertDatabaseCount('recipes', 0);
    }

    public function test_generate_command_creates_an_unpublished_recipe_from_a_faked_gemini_response(): void
    {
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => implode("\n", [
                'TITLE: Quick Nepali Momo',
                'DESCRIPTION: Steamed dumplings.',
                'CUISINE: Nepali',
                'MEAL: dinner',
                'DIFFICULTY: medium',
                'PREP_TIME: 30 mins',
                'COOK_TIME: 20 mins',
                'SERVINGS: 4',
                'INGREDIENTS:',
                '- 500g | minced chicken',
                '- 2 cups | flour',
                'BODY:',
                'Mix the filling.',
                'Steam the dumplings.',
                'TAGS: momo, nepali',
            ])]]]]],
        ])]);
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_recipe_enabled' => true, 'ai_recipe_daily_limit' => 5]);
        AiRecipeTopic::create(['keyword' => 'Nepali momo', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-recipes')->assertExitCode(0);

        $recipe = Recipe::where('title', 'Quick Nepali Momo')->firstOrFail();
        $this->assertFalse($recipe->is_published);
        $this->assertNotNull($recipe->ai_recipe_topic_id);
        $this->assertCount(2, $recipe->ingredients);
        $this->assertSame('medium', $recipe->difficulty);
        $this->assertSame('dinner', $recipe->meal_type);
    }

    public function test_generate_command_stops_once_the_daily_limit_is_reached(): void
    {
        Http::preventStrayRequests();
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => implode("\n", [
                'TITLE: A Recipe',
                'DESCRIPTION: D',
                'CUISINE: Nepali',
                'MEAL: dinner',
                'DIFFICULTY: easy',
                'PREP_TIME: 5',
                'COOK_TIME: 5',
                'SERVINGS: 2',
                'INGREDIENTS:',
                '- 1 | egg',
                'BODY:',
                'Cook it.',
                'TAGS: t',
            ])]]]]],
        ])]);
        app(\App\Services\SiteSettingsService::class)->save(['gemini_api_key' => 'fake-key', 'ai_recipe_enabled' => true, 'ai_recipe_daily_limit' => 1]);
        AiRecipeTopic::create(['keyword' => 'Topic A', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        AiRecipeTopic::create(['keyword' => 'Topic B', 'language' => 'en', 'frequency' => 'weekly', 'is_active' => true]);
        User::create([
            'uuid' => Str::uuid(), 'name' => 'Sys', 'username' => 'sysadmin',
            'email' => 'sysadmin@example.com', 'password' => bcrypt('secret-pass-1'), 'role' => 'admin',
        ]);

        $this->artisan('ai:generate-recipes')->assertExitCode(0);

        $this->assertDatabaseCount('recipes', 1);
    }
}
