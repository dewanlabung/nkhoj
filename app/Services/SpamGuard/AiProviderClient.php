<?php

namespace App\Services\SpamGuard;

use Illuminate\Support\Facades\Http;

/**
 * Talks directly to each AI provider's own API (not Nkhoj's internal AI
 * gateway) so admins can paste their own key and pick their own model,
 * as AI Spam Guard's Settings screen shows.
 */
class AiProviderClient
{
    public const PROVIDERS = [
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic Claude',
        'gemini' => 'Google Gemini',
        'deepseek' => 'DeepSeek',
        'openrouter' => 'OpenRouter',
    ];

    /** Short default model lists shown until "Refresh model list" fetches live ones. */
    public const DEFAULT_MODELS = [
        'openai' => ['gpt-5.4-mini' => 'GPT-5.4 mini', 'gpt-5.4' => 'GPT-5.4'],
        'anthropic' => ['claude-opus-5-5' => 'Claude Opus 5.5', 'claude-sonnet-5-5' => 'Claude Sonnet 5.5', 'claude-haiku-5-5' => 'Claude Haiku 5.5'],
        'gemini' => ['gemini-2.5-flash' => 'Gemini 2.5 Flash', 'gemini-2.5-pro' => 'Gemini 2.5 Pro'],
        'deepseek' => ['deepseek-chat' => 'DeepSeek Chat'],
        'openrouter' => ['openai/gpt-5.4-mini' => 'OpenAI: GPT-5.4 mini'],
    ];

    /** DeepSeek's API is text-only; every other provider here can read images. */
    public function supportsImages(string $provider): bool
    {
        return $provider !== 'deepseek';
    }

    /**
     * Runs a spam check and returns ['verdict','confidence','reasoning','tokens_used'].
     * Throws RuntimeException on any transport/parsing failure.
     */
    public function check(string $provider, string $model, string $apiKey, string $systemPrompt, string $userText, array $imageUrls = []): array
    {
        if (! $this->supportsImages($provider)) {
            $imageUrls = [];
        }

        [$raw, $tokens] = match ($provider) {
            'openai', 'deepseek', 'openrouter' => $this->callOpenAiCompatible($provider, $model, $apiKey, $systemPrompt, $userText, $imageUrls),
            'anthropic' => $this->callAnthropic($model, $apiKey, $systemPrompt, $userText, $imageUrls),
            'gemini' => $this->callGemini($model, $apiKey, $systemPrompt, $userText, $imageUrls),
            default => throw new \RuntimeException("Unknown AI provider '{$provider}'."),
        };

        $parsed = $this->parseVerdictJson($raw);

        return [
            'verdict' => $parsed['verdict'] ?? 'clean',
            'confidence' => (int) ($parsed['confidence'] ?? 0),
            'reasoning' => (string) ($parsed['reasoning'] ?? ''),
            'tokens_used' => $tokens,
        ];
    }

    /**
     * A plain prompt/response call, for callers (e.g. Site Health) that want
     * this provider/key infrastructure without the spam-verdict JSON contract
     * `check()` enforces. Returns the raw text reply.
     */
    public function complete(string $provider, string $model, string $apiKey, string $systemPrompt, string $userText): string
    {
        [$raw] = match ($provider) {
            'openai', 'deepseek', 'openrouter' => $this->callOpenAiCompatible($provider, $model, $apiKey, $systemPrompt, $userText, [], forceJson: false, maxTokens: 1200),
            'anthropic' => $this->callAnthropic($model, $apiKey, $systemPrompt, $userText, [], maxTokens: 1200),
            'gemini' => $this->callGemini($model, $apiKey, $systemPrompt, $userText, []),
            default => throw new \RuntimeException("Unknown AI provider '{$provider}'."),
        };

        return $raw;
    }

    public function testConnection(string $provider, string $model, string $apiKey): array
    {
        try {
            $models = $this->listModels($provider, $apiKey);

            return ['ok' => true, 'message' => count($models).' model(s) available.'];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /** Returns [model_id => label] fetched live from the provider, or throws. */
    public function listModels(string $provider, string $apiKey): array
    {
        $response = match ($provider) {
            'openai' => Http::withToken($apiKey)->timeout(10)->get('https://api.openai.com/v1/models'),
            'deepseek' => Http::withToken($apiKey)->timeout(10)->get('https://api.deepseek.com/models'),
            'openrouter' => Http::withToken($apiKey)->timeout(10)->get('https://openrouter.ai/api/v1/models'),
            'anthropic' => Http::withHeaders(['x-api-key' => $apiKey, 'anthropic-version' => '2023-06-01'])->timeout(10)->get('https://api.anthropic.com/v1/models'),
            'gemini' => Http::withHeaders(['x-goog-api-key' => $apiKey])->timeout(10)->get('https://generativelanguage.googleapis.com/v1beta/models'),
            default => throw new \RuntimeException("Unknown AI provider '{$provider}'."),
        };

        if ($response->failed()) {
            throw new \RuntimeException("Provider rejected the request ({$response->status()}): ".$response->json('error.message', $response->body()));
        }

        return match ($provider) {
            'gemini' => collect($response->json('models', []))
                ->mapWithKeys(fn ($m) => [str_replace('models/', '', $m['name']) => $m['displayName'] ?? $m['name']])
                ->all(),
            default => collect($response->json('data', []))
                ->mapWithKeys(fn ($m) => [$m['id'] => $m['id']])
                ->all(),
        };
    }

    private function callOpenAiCompatible(string $provider, string $model, string $apiKey, string $systemPrompt, string $userText, array $imageUrls, bool $forceJson = true, int $maxTokens = 400): array
    {
        $base = match ($provider) {
            'openai' => 'https://api.openai.com/v1',
            'deepseek' => 'https://api.deepseek.com',
            'openrouter' => 'https://openrouter.ai/api/v1',
        };

        $content = empty($imageUrls)
            ? $userText
            : array_merge(
                [['type' => 'text', 'text' => $userText]],
                array_map(fn ($url) => ['type' => 'image_url', 'image_url' => ['url' => $url]], $imageUrls)
            );

        $body = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $content],
            ],
        ];

        if ($forceJson && ($provider === 'openai' || $provider === 'deepseek')) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $response = Http::withToken($apiKey)->timeout(30)->post("{$base}/chat/completions", $body);

        if ($response->failed()) {
            throw new \RuntimeException("{$provider} error {$response->status()}: ".$response->json('error.message', $response->body()));
        }

        return [
            $response->json('choices.0.message.content', ''),
            (int) $response->json('usage.total_tokens', 0),
        ];
    }

    private function callAnthropic(string $model, string $apiKey, string $systemPrompt, string $userText, array $imageUrls, int $maxTokens = 400): array
    {
        $content = array_merge(
            [['type' => 'text', 'text' => $userText]],
            array_map(fn ($url) => ['type' => 'image', 'source' => ['type' => 'url', 'url' => $url]], $imageUrls)
        );

        $response = Http::withHeaders([
            'x-api-key' => $apiKey,
            'anthropic-version' => '2023-06-01',
        ])->timeout(30)->post('https://api.anthropic.com/v1/messages', [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'system' => $systemPrompt,
            'messages' => [['role' => 'user', 'content' => $content]],
        ]);

        if ($response->failed()) {
            throw new \RuntimeException("Anthropic error {$response->status()}: ".$response->json('error.message', $response->body()));
        }

        return [
            $response->json('content.0.text', ''),
            (int) $response->json('usage.input_tokens', 0) + (int) $response->json('usage.output_tokens', 0),
        ];
    }

    private function callGemini(string $model, string $apiKey, string $systemPrompt, string $userText, array $imageUrls): array
    {
        $parts = [['text' => "{$systemPrompt}\n\n{$userText}"]];

        foreach ($imageUrls as $url) {
            $image = $this->fetchImageAsBase64($url);
            if ($image) {
                $parts[] = ['inline_data' => ['mime_type' => $image['mime'], 'data' => $image['base64']]];
            }
        }

        $response = Http::withHeaders(['x-goog-api-key' => $apiKey])->timeout(30)
            ->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent", [
                'contents' => [['parts' => $parts]],
            ]);

        if ($response->failed()) {
            throw new \RuntimeException("Gemini error {$response->status()}: ".$response->json('error.message', $response->body()));
        }

        return [
            $response->json('candidates.0.content.parts.0.text', ''),
            (int) $response->json('usageMetadata.totalTokenCount', 0),
        ];
    }

    private function fetchImageAsBase64(string $url): ?array
    {
        try {
            $response = Http::timeout(15)->get($url);
            if ($response->failed()) {
                return null;
            }

            $mime = $response->header('Content-Type') ?: 'image/jpeg';

            return ['mime' => explode(';', $mime)[0], 'base64' => base64_encode($response->body())];
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseVerdictJson(string $raw): array
    {
        $clean = preg_replace('/^```(?:json)?\s*/m', '', $raw);
        $clean = preg_replace('/```\s*$/m', '', $clean);

        return json_decode(trim($clean), true) ?? [];
    }
}
