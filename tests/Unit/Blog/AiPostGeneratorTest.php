<?php

namespace Tests\Unit\Blog;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Models\AiPostTopic;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AiPostGeneratorTest extends TestCase
{
    public function test_retired_or_empty_models_fall_back_to_the_default(): void
    {
        foreach ([null, '', 'gemini-1.5-flash', 'gemini-1.5-pro', 'gemini-2.0-flash'] as $saved) {
            $this->assertSame(GenerateAiPost::DEFAULT_MODEL, GenerateAiPost::resolveModel($saved));
        }
        $this->assertSame('gemini-3.5-flash-lite', GenerateAiPost::resolveModel('gemini-3.5-flash-lite'));
    }

    public function test_twice_daily_topic_runs_morning_and_evening_but_not_twice_in_a_row(): void
    {
        Carbon::setTestNow('2027-01-10 17:00:00');

        $topic = new AiPostTopic(['frequency' => 'twice_daily']);
        $topic->last_run_at = Carbon::parse('2027-01-10 06:00:00');
        $this->assertTrue($topic->isDueToday());

        $topic->last_run_at = Carbon::parse('2027-01-10 16:55:00');
        $this->assertFalse($topic->isDueToday());

        $daily = new AiPostTopic(['frequency' => 'daily']);
        $daily->last_run_at = Carbon::parse('2027-01-10 06:00:00');
        $this->assertFalse($daily->isDueToday());

        Carbon::setTestNow();
    }
}
