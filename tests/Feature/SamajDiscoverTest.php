<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category;
use App\Domains\Samaj\Models\Samaj;
use App\Domains\Samaj\Models\SamajChapter;
use App\Domains\Samaj\Models\SamajChapterMember;
use App\Domains\Samaj\Models\SamajMember;
use App\Domains\Samaj\Services\SamajRecommendations;
use App\Models\UserEngagement\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/** "Samaj Discover" — recommended groups on the /samaj hub. See SamajRecommendations. */
class SamajDiscoverTest extends TestCase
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

    private function makeSamaj(User $owner, array $attrs = []): Samaj
    {
        $this->actingAs($owner);
        $this->post('/samaj', array_merge(['name' => 'Discover Group ' . Str::random(6), 'privacy' => 'public'], $attrs));
        $samaj = Samaj::where('created_by_id', $owner->id)->latest('id')->firstOrFail();
        if ($attrs) {
            $samaj->update($attrs);
        }

        return $samaj;
    }

    public function test_a_samaj_sharing_a_topic_with_one_you_belong_to_is_recommended(): void
    {
        $topic = Category::create(['name_en' => 'Cooking', 'slug' => 'cooking-' . Str::random(6), 'is_active' => true]);

        $viewer = $this->user();
        $myGroupOwner = $this->user();
        $mySamaj = $this->makeSamaj($myGroupOwner, ['category_id' => $topic->id]);
        SamajMember::create(['samaj_id' => $mySamaj->id, 'user_id' => $viewer->id, 'status' => 'approved']);

        $otherOwner = $this->user();
        $sameTopicSamaj = $this->makeSamaj($otherOwner, ['category_id' => $topic->id]);

        $recommended = SamajRecommendations::forUser($viewer);

        $this->assertTrue($recommended->pluck('id')->contains($sameTopicSamaj->id));
    }

    public function test_a_samaj_you_already_belong_to_is_never_recommended(): void
    {
        $viewer = $this->user();
        $owner = $this->user();
        $samaj = $this->makeSamaj($owner);
        SamajMember::create(['samaj_id' => $samaj->id, 'user_id' => $viewer->id, 'status' => 'approved']);

        $recommended = SamajRecommendations::forUser($viewer);

        $this->assertFalse($recommended->pluck('id')->contains($samaj->id));
    }

    public function test_a_samaj_with_mutual_members_is_recommended(): void
    {
        $viewer = $this->user();
        $friend = $this->user();

        $myOwner = $this->user();
        $mySamaj = $this->makeSamaj($myOwner);
        SamajMember::create(['samaj_id' => $mySamaj->id, 'user_id' => $viewer->id, 'status' => 'approved']);
        SamajMember::create(['samaj_id' => $mySamaj->id, 'user_id' => $friend->id, 'status' => 'approved']);

        $otherOwner = $this->user();
        $otherSamaj = $this->makeSamaj($otherOwner);
        SamajMember::create(['samaj_id' => $otherSamaj->id, 'user_id' => $friend->id, 'status' => 'approved']);

        $recommended = SamajRecommendations::forUser($viewer);

        $this->assertTrue($recommended->pluck('id')->contains($otherSamaj->id));
    }

    public function test_a_samaj_with_a_chapter_in_the_same_city_is_recommended(): void
    {
        $viewer = $this->user();

        $myOwner = $this->user();
        $mySamaj = $this->makeSamaj($myOwner, ['module_chapters' => true]);
        SamajMember::create(['samaj_id' => $mySamaj->id, 'user_id' => $viewer->id, 'status' => 'approved']);
        $myChapter = SamajChapter::create(['samaj_id' => $mySamaj->id, 'created_by_id' => $viewer->id, 'name' => 'Ansan']);
        SamajChapterMember::create(['chapter_id' => $myChapter->id, 'user_id' => $viewer->id]);

        $otherOwner = $this->user();
        $otherSamaj = $this->makeSamaj($otherOwner, ['module_chapters' => true]);
        SamajChapter::create(['samaj_id' => $otherSamaj->id, 'created_by_id' => $otherOwner->id, 'name' => 'Ansan-si']);

        $recommended = SamajRecommendations::forUser($viewer);

        $this->assertTrue($recommended->pluck('id')->contains($otherSamaj->id));
    }

    public function test_an_unrelated_samaj_with_no_signal_is_not_recommended(): void
    {
        $viewer = $this->user();
        $otherOwner = $this->user();
        $unrelated = $this->makeSamaj($otherOwner);

        $recommended = SamajRecommendations::forUser($viewer);

        $this->assertFalse($recommended->pluck('id')->contains($unrelated->id));
    }

    public function test_discover_strip_shows_on_the_default_hub_view_but_not_while_searching(): void
    {
        $topic = Category::create(['name_en' => 'Travel', 'slug' => 'travel-' . Str::random(6), 'is_active' => true]);
        $viewer = $this->user();
        $myOwner = $this->user();
        $mySamaj = $this->makeSamaj($myOwner, ['category_id' => $topic->id]);
        SamajMember::create(['samaj_id' => $mySamaj->id, 'user_id' => $viewer->id, 'status' => 'approved']);

        $otherOwner = $this->user();
        $recommendedSamaj = $this->makeSamaj($otherOwner, ['category_id' => $topic->id]);

        $this->actingAs($viewer);
        $this->get('/samaj')->assertOk()->assertSee('Recommended for you')->assertSee($recommendedSamaj->name);
        $this->get('/samaj?q=something')->assertOk()->assertDontSee('Recommended for you');
    }
}
