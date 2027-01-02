<?php

namespace App\Domains\Visa\Services;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Explains a score in plain Nepali. It is given only question names and points: no name,
 * no dates, no income, nothing typed by the member. It does not decide anything.
 */
class VisaAdvisor
{
    private const DAILY_LIMIT = 100;

    public function __construct(private SiteSettingsService $settings) {}

    public function available(): bool
    {
        return \App\Services\AiKeys::has('gemini');
    }

    public function explain(string $title, array $score): string
    {
        $s = $this->settings->get();
        if (!($key = (\App\Services\AiKeys::get('gemini') ?? ''))) {
            throw new RuntimeException('AI व्याख्या अहिले उपलब्ध छैन।');
        }
        $facts = json_encode(['survey' => $title] + array_intersect_key($score, array_flip(['total', 'max', 'pass', 'passed', 'steps', 'next'])), JSON_UNESCAPED_UNICODE);

        return Cache::remember('visa-advice:' . md5($facts), now()->addDays(7), function () use ($s, $key, $facts) {
            $counter = 'visa-advice-count:' . now()->toDateString();
            Cache::add($counter, 0, now()->addDays(2));
            if (Cache::increment($counter) > self::DAILY_LIMIT) {
                throw new RuntimeException('आजको AI सीमा पुग्यो। भोलि फेरि प्रयास गर्नुहोस्।');
            }
            $prompt = "You help Nepali people in South Korea. Below are the results of a points checklist made by the site.\n"
                . "Write at most 90 words in simple Nepali: what is strong, and which of the listed next items to work on first.\n"
                . "Use only these results. State no visa rule, law, amount or date. Do not promise approval. Plain text only.\n"
                . "Give official names in Nepali followed by the Korean name in brackets when it appears below.\n\nRESULTS:\n" . $facts;
            try {
                $model = GenerateAiPost::resolveModel($s['gemini_model'] ?? null);
                $response = Http::withHeaders(['x-goog-api-key' => $key])->timeout(40)->post(
                    "https://generativelanguage.googleapis.com/v1beta/models/$model:generateContent",
                    ['contents' => [['parts' => [['text' => $prompt]]]], 'generationConfig' => ['temperature' => 0.2, 'maxOutputTokens' => 4096]],
                )->throw();
                $text = trim(strip_tags(collect($response->json('candidates.0.content.parts'))->reject(fn ($p) => !empty($p['thought']))->pluck('text')->implode('')));
            } catch (\Throwable $e) {
                report($e);
                throw new RuntimeException('AI ले जवाफ दिएन। पछि फेरि प्रयास गर्नुहोस्।');
            }
            if ($text === '') {
                throw new RuntimeException('AI ले जवाफ दिएन। पछि फेरि प्रयास गर्नुहोस्।');
            }

            return mb_substr($text, 0, 1500);
        });
    }
}
