<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;

/** Thin wrapper around the Gemini generateContent API, shared by ai:generate-posts and PostContentCompleter. */
class GeminiClient
{
    public function generateText(string $prompt, string $apiKey, string $model, int $maxOutputTokens = 8192, float $temperature = 0.7): ?string
    {
        // The key goes in a header, not the address, so a timeout or error message never carries it into a log.
        $url = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $response = Http::withHeaders(['x-goog-api-key' => $apiKey])->timeout(60)->post($url, [
            'contents' => [['parts' => [['text' => $prompt]]]],
            // Newer Gemini models count their thinking against this limit, so leave room for a full article.
            'generationConfig' => ['temperature' => $temperature, 'maxOutputTokens' => $maxOutputTokens],
        ]);

        if ($response->failed()) {
            return null;
        }

        $text = collect($response->json('candidates.0.content.parts', []))
            ->reject(fn ($part) => !empty($part['thought']))
            ->pluck('text')->filter()->implode('');

        return $text !== '' ? $text : null;
    }
}
