<?php

namespace Tests\Feature;

use App\Domains\Blog\Models\Category as Topic;
use App\Domains\Blog\Models\TopicRule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The 14 "Life in Korea" topics seeded by the 2027_01_07 migration, and the
 * word/hashtag rules that file an unfiled post into the matching one.
 */
class LifeInKoreaTopicsSeedTest extends TestCase
{
    use RefreshDatabase;

    private const SLUGS = [
        'thrifty-living-tricks', 'grocery-shopping', 'everyday-korean-phrases', 'buying-a-car',
        'visa-upgrade-paths', 'gov24-e-government-services', 'eps-worker-rights',
        'local-government-services', 'housing-jeonse-wolse', 'healthcare-nhis',
        'banking-remittances', 'year-end-tax-settlement', 'driving-license-conversion', 'legal-aid',
    ];

    public function test_all_fourteen_topics_exist_active_with_an_icon(): void
    {
        $topics = Topic::whereIn('slug', self::SLUGS)->get()->keyBy('slug');

        $this->assertCount(14, $topics);
        foreach ($topics as $topic) {
            $this->assertTrue($topic->is_active);
            $this->assertNotEmpty($topic->icon);
        }
    }

    public function test_a_word_rule_files_an_unfiled_post_into_its_topic(): void
    {
        $rule = TopicRule::matchFor([], 'Looking for advice on a jeonse deposit refund.');

        $this->assertNotNull($rule);
        $this->assertSame('housing-jeonse-wolse', $rule->topic->slug);
    }

    public function test_a_hashtag_rule_files_an_unfiled_post_into_its_topic(): void
    {
        $rule = TopicRule::matchFor(['gov24'], 'Random text with no other clue.');

        $this->assertNotNull($rule);
        $this->assertSame('gov24-e-government-services', $rule->topic->slug);
    }
}
