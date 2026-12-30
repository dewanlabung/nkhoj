<?php

namespace App\Domains\Blog\Commands;

use App\Domains\Blog\Concerns\SavesPostContent;
use App\Models\QnA\AiPostTopic;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;

class GenerateAiPost extends Command
{
    use SavesPostContent;

    protected $signature = 'ai:generate-posts {--topic=} {--force}';
    protected $description = 'Generate AI draft posts from configured topics using Gemini API';

    /** Default text model. Gemini 1.5 and 2.0 models have been shut down by Google. */
    public const DEFAULT_MODEL = 'gemini-3.8-flash';

    /** Model used for featured images when that setting is on. */
    public const IMAGE_MODEL = 'gemini-3.1-flash-image';

    /** Text models offered in Admin → AI Content. */
    public const MODELS = [
        'gemini-3.8-flash'      => 'gemini-3.8-flash (best quality, recommended)',
        'gemini-3.6-flash'      => 'gemini-3.6-flash',
        'gemini-3.5-flash-lite' => 'gemini-3.5-flash-lite (fastest, lowest cost)',
    ];

    private string $geminiKey = '';
    private string $geminiModel = self::DEFAULT_MODEL;
    private bool $makeImages = false;

    /** A saved model that is empty or retired by Google falls back to the default. */
    public static function resolveModel(?string $model): string
    {
        $model = trim((string) $model);
        if ($model === '' || preg_match('/^gemini-(1\.|2\.0)/', $model)) {
            return self::DEFAULT_MODEL;
        }
        return $model;
    }

    public function handle(): int
    {
        $settings = $this->getSettings();
        $this->geminiKey   = $settings['gemini_api_key'] ?? env('GEMINI_API_KEY', '');
        $this->geminiModel = self::resolveModel($settings['gemini_model'] ?? null);
        $this->makeImages  = !empty($settings['ai_generate_images']);

        if (empty($this->geminiKey)) {
            $this->error('No Gemini API key configured. Set it in Admin → AI Content → Settings.');
            return 1;
        }

        $query = AiPostTopic::where('is_active', true);
        if ($this->option('topic')) {
            $query->where('id', $this->option('topic'));
        }
        $topics = $query->get();

        if ($topics->isEmpty()) {
            $this->info('No active topics found.');
            return 0;
        }

        $systemUser = User::where('role', 'admin')->first();
        if (!$systemUser) {
            $this->error('No admin user found to assign posts to.');
            return 1;
        }

        foreach ($topics as $topic) {
            if (!$this->option('force') && !$topic->isDueToday()) {
                $this->line("Skipping [{$topic->keyword}] — not due yet.");
                continue;
            }

            $this->info("Processing topic: {$topic->keyword}");
            $context = $this->fetchRssContext($topic->rss_source, $topic->keyword);

            $languages = match($topic->language) {
                'en'   => ['en'],
                'ne'   => ['ne'],
                default => ['en', 'ne'],
            };

            foreach ($languages as $lang) {
                $this->generatePost($topic, $context, $lang, $systemUser->id);
            }

            $topic->update(['last_run_at' => now()]);
        }

        $this->info('Done.');
        return 0;
    }

    private function generatePost(AiPostTopic $topic, string $context, string $lang, int $authorId): void
    {
        $isNepali = $lang === 'ne';
        $langLabel = $isNepali ? 'Nepali (Devanagari script)' : 'English';

        $accuracy = "Do not invent numbers, dates, fees or laws. Use only facts from the context; where a fact is not in it, tell readers to check the official source.";

        $prompt = $isNepali
            ? "तपाईं एक नेपाली पत्रकार हुनुहुन्छ। निम्न विषयमा नेपाली भाषामा (देवनागरी लिपिमा) एउटा जानकारीमूलक लेख लेख्नुहोस्:\n\nविषय: {$topic->keyword}\n\nसन्दर्भ जानकारी:\n{$context}\n\nकृपया यो ढाँचामा जवाफ दिनुहोस्:\nSHIRSHAK: [लेखको शीर्षक]\nSARAMSH: [2-3 वाक्यको सारांश]\nLEKH:\n[पूरा लेख, कम्तीमा 400 शब्द, अनुच्छेदमा विभाजित]\nTAGS: [3-5 ट्याग, अल्पविरामले छुट्याइएका]\n\n{$accuracy}"
            : "You are a professional journalist. Write an informative article in English about the following topic:\n\nTopic: {$topic->keyword}\n\nContext from recent news:\n{$context}\n\nRespond in this exact format:\nTITLE: [Article title]\nEXCERPT: [2-3 sentence summary]\nBODY:\n[Full article, minimum 400 words, divided into paragraphs]\nTAGS: [3-5 tags, comma separated]\n\n{$accuracy}";

        $generated = $this->callGemini($prompt);
        if (!$generated) {
            $this->warn("  Failed to generate {$langLabel} post for [{$topic->keyword}]");
            return;
        }

        $parsed = $this->parseResponse($generated, $isNepali);
        if (!$parsed['title']) {
            $this->warn("  Could not parse response for [{$topic->keyword}] ({$langLabel})");
            return;
        }

        $categoryId = $topic->category_id ?? Category::first()?->id;
        $slug       = (Str::slug($parsed['title']) ?: 'ai-post') . '-' . Str::random(5);

        $post = Post::create([
            'uuid'          => (string) Str::uuid(),
            'author_id'     => $authorId,
            'category_id'   => $categoryId,
            'slug'          => $slug,
            'title'         => $parsed['title'],
            'excerpt'       => $parsed['excerpt'],
            'body'          => $this->textToBlocks($parsed['body'], true),
            'status'        => 'draft',
            'post_format'   => 'article',
            'sources'       => [['label' => 'AI generated', 'url' => $topic->rss_source ?: '']],
            'published_at'  => null,
            'thumbnail_url' => $this->makeImages ? $this->generateImage($parsed['title'], $topic->keyword) : null,
        ]);

        $this->syncTags($post, implode(',', $parsed['tags']));

        $this->info("  Created {$langLabel} draft: {$parsed['title']}");
    }

    private function callGemini(string $prompt): ?string
    {
        $url     = "https://generativelanguage.googleapis.com/v1beta/models/{$this->geminiModel}:generateContent?key={$this->geminiKey}";
        $payload = json_encode([
            'contents' => [['parts' => [['text' => $prompt]]]],
            // Newer Gemini models count their thinking against this limit, so leave room for a full article.
            'generationConfig' => ['temperature' => 0.7, 'maxOutputTokens' => 8192],
        ]);

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 60,
        ]);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) return null;

        $data = json_decode($response, true);
        $text = collect($data['candidates'][0]['content']['parts'] ?? [])
            ->reject(fn ($part) => !empty($part['thought']))
            ->pluck('text')->filter()->implode('');

        return $text !== '' ? $text : null;
    }

    /** Makes a featured image with Gemini and saves it under public/uploads/posts. Null when it fails. */
    private function generateImage(string $title, string $keyword): ?string
    {
        $prompt = "A wide editorial featured image for a news article titled \"{$title}\" about {$keyword}, "
            . 'for Nepali readers living in South Korea. Realistic, warm light, no text, no letters, no logos.';

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . self::IMAGE_MODEL . ":generateContent?key={$this->geminiKey}";
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 90,
        ]);
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($httpCode !== 200 || !$response) {
            $this->warn('  Featured image failed (HTTP ' . $httpCode . '); saving the draft without one.');
            return null;
        }

        $parts = json_decode($response, true)['candidates'][0]['content']['parts'] ?? [];
        $image = collect($parts)->first(fn ($part) => !empty($part['inlineData']['data']));
        $bytes = $image ? base64_decode($image['inlineData']['data'], true) : false;
        if (!$bytes) {
            $this->warn('  No image came back; saving the draft without one.');
            return null;
        }

        $dir = public_path('uploads/posts');
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        $filename = 'ai_' . time() . '_' . Str::random(8) . '.webp';

        try {
            (new ImageManager(new Driver()))->decode($bytes)->scaleDown(1200, 675)->encodeUsingFormat(Format::WEBP, quality: 80)->save($dir . '/' . $filename);
        } catch (\Throwable $e) {
            $this->warn('  Could not save the image: ' . $e->getMessage());
            return null;
        }

        return '/uploads/posts/' . $filename;
    }

    private function fetchRssContext(?string $rssUrl, string $keyword): string
    {
        if (!$rssUrl) return "Write based on your knowledge of: {$keyword}";

        $ch = curl_init($rssUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; nkhoj-bot/1.0)',
        ]);
        $xml = curl_exec($ch);
        curl_close($ch);

        if (!$xml) return "Write based on your knowledge of: {$keyword}";

        // Parse RSS items (suppress XML errors for malformed feeds)
        libxml_use_internal_errors(true);
        $feed  = simplexml_load_string($xml);
        libxml_clear_errors();

        if (!$feed) return "Write based on your knowledge of: {$keyword}";

        $items   = $feed->channel->item ?? $feed->entry ?? [];
        $context = '';
        $count   = 0;

        foreach ($items as $item) {
            if ($count >= 5) break;
            $title       = (string)($item->title ?? '');
            $description = strip_tags((string)($item->description ?? $item->summary ?? ''));
            if (!$title) continue;
            $context .= "- {$title}: " . Str::limit($description, 200) . "\n";
            $count++;
        }

        return $context ?: "Write based on your knowledge of: {$keyword}";
    }

    private function parseResponse(string $text, bool $isNepali): array
    {
        $titleKey   = $isNepali ? 'SHIRSHAK' : 'TITLE';
        $excerptKey = $isNepali ? 'SARAMSAH|SARAMSAH|SARAMSH' : 'EXCERPT';
        $bodyKey    = $isNepali ? 'LEKH' : 'BODY';

        preg_match("/{$titleKey}:\s*(.+)/u", $text, $titleMatch);
        // Excerpt: from its key up to the body key (it used to run to the end of the answer).
        preg_match("/(?:{$excerptKey}):\s*(.+?)\s*(?:{$bodyKey}:|$)/su", $text, $excerptMatch);

        // Body: everything between BODY/LEKH: and TAGS:
        preg_match("/{$bodyKey}:\s*(.+?)(?:TAGS:|$)/su", $text, $bodyMatch);
        preg_match('/TAGS:\s*(.+)/u', $text, $tagsMatch);

        return [
            'title'   => trim(str_replace(['**', '__'], '', $titleMatch[1] ?? '')),
            'excerpt' => trim(str_replace(['**', '__'], '', $excerptMatch[1] ?? '')),
            'body'    => trim($bodyMatch[1] ?? $text),
            'tags'    => array_values(array_filter(array_map(fn ($t) => trim($t, " \t#[]"), explode(',', $tagsMatch[1] ?? '')))),
        ];
    }

    private function getSettings(): array
    {
        return app(SiteSettingsService::class)->get();
    }
}
