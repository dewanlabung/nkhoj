<?php

namespace App\Domains\Blog\Commands;

use App\Domains\Blog\Concerns\SavesPostContent;
use App\Domains\Blog\Models\Poll;
use App\Models\QnA\AiPostTopic;
use App\Models\Blog\Category;
use App\Models\Blog\Post;
use App\Models\UserEngagement\User;
use App\Services\AiArticleParser;
use App\Services\SiteSettingsService;
use App\Services\Topics;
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
        $this->geminiKey   = (\App\Services\AiKeys::get('gemini') ?? '');
        $this->geminiModel = self::resolveModel($settings['gemini_model'] ?? null);
        $this->makeImages  = !empty($settings['ai_generate_images']);

        if (empty($this->geminiKey)) {
            $this->error('No Gemini API key configured. Set it in Admin → Settings → AI.');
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
            ['context' => $context, 'sources' => $sources] = $this->fetchRssItems($topic->rss_source, $topic->keyword);

            $languages = match($topic->language) {
                'en'   => ['en'],
                'ne'   => ['ne'],
                default => ['en', 'ne'],
            };

            foreach ($languages as $lang) {
                $this->generatePost($topic, $context, $sources, $lang, $systemUser->id);
            }

            $topic->update(['last_run_at' => now()]);
        }

        $this->info('Done.');
        return 0;
    }

    /**
     * Writer rules every AI-generated article must follow, regardless of language.
     * This is the site's standing article prompt (see docs/AI_ARTICLE_STYLE.md): edit it
     * here so the daily runs and every topic pick up the change together.
     */
    public static function writerRules(bool $isNepali): string
    {
        if ($isNepali) {
            return implode("\n", [
                'भाषा: पूरै लेख सरल, व्यावसायिक नेपाली (देवनागरी) मा लेख्नुहोस्। अंग्रेजी वाक्य नलेख्नुहोस्; आवश्यक अंग्रेजी शब्द मात्र कोष्ठकमा राख्नुहोस्।',
                'कोरियाली शब्द: E-9, EPS, Gov24 जस्ता आधिकारिक कोड ल्याटिन अक्षरमै राख्नुहोस्। कोरियाली कार्यालय, फारम वा ठाउँको नाम हङ्गुलमा लेखेर कोष्ठकमा नेपाली अर्थ दिनुहोस्, जस्तै 외국인등록증 (विदेशी दर्ता कार्ड)।',
                'LEKH को ढाँचा: (१) २–३ वाक्यको परिचय अनुच्छेद; (२) ३ देखि ५ खण्ड, प्रत्येक खण्ड छुट्टै लाइनमा "खण्ड: [उपशीर्षक]" बाट सुरु, त्यसपछि त्यस खण्डका अनुच्छेद वा क्रमबद्ध चरण; (३) "निष्कर्ष:" लाइन र त्यसपछि छोटो निष्कर्ष; (४) अन्तिम लाइन "थप जानकारी:" र त्यसपछि पाठकले जाँच्नुपर्ने आधिकारिक वेबसाइट वा हेल्पलाइन।',
                'PRASHNA_UTTAR मा पाठकले साँच्चै सोध्ने ३–५ प्रश्न र छोटो स्पष्ट जवाफ दिनुहोस्।',
                'TAGS: ३–५ छोटा ट्याग, साइटमा पहिले नै भएका ट्यागजस्तै सरल शब्द, र एउटा नेपालीइनकोरिया।',
                'कच्चा HTML ट्याग (जस्तै <br>, <div>, <p>), HTML कोड (&nbsp;), वा Markdown चिन्ह (**, ##, -) कहिल्यै नलेख्नुहोस्; सादा पाठ मात्र।',
                'संख्या, मिति, शुल्क वा कानुनी कुरा नबनाउनुहोस्। सन्दर्भमा नभएको तथ्यको लागि पाठकलाई आधिकारिक स्रोत जाँच्न भन्नुहोस्।',
            ]);
        }

        return implode("\n", [
            'Write in clear, professional English.',
            'Keep official codes (E-9, EPS, Gov24) in Latin script; write Korean office, form or place names in Hangul with a short English explanation, e.g. 외국인등록증 (residence card).',
            'BODY structure: (1) a 2-3 sentence introduction; (2) 3 to 5 sections, each starting on its own line with "Section: [heading]", followed by its paragraphs or numbered steps; (3) a line "Conclusion:" and a short conclusion; (4) a last line "More information:" naming the official websites or helplines readers should check.',
            'FAQ: 3-5 real reader questions with short, clear answers.',
            'TAGS: 3-5 short, simple tags.',
            'Never write raw HTML tags (like <br>, <div>, <p>), HTML entities (&nbsp;) or Markdown symbols (**, ##, -); plain text only.',
            'Do not invent numbers, dates, fees or laws. Use only facts from the context; where a fact is not in it, tell readers to check the official source.',
        ]);
    }

    /**
     * Turns the writer rules' section markers into heading blocks, so an article reads
     * as introduction, sections, conclusion and a closing "more information" part.
     */
    public static function structureBlocks(array $blocks): array
    {
        $markers = [
            '/^(?:खण्ड|Section)\s*[:：]\s*(.+)$/u'   => null,
            '/^(निष्कर्ष|Conclusion)\s*[:：]\s*(.*)$/u'   => 'निष्कर्ष',
            '/^(थप जानकारी|More information)\s*[:：]\s*(.*)$/u' => 'थप जानकारी',
        ];

        $out = [];
        foreach ($blocks as $block) {
            $text = is_string($block['content'] ?? null) ? trim($block['content']) : null;
            if (($block['type'] ?? '') !== 'paragraph' || $text === null) {
                $out[] = $block;
                continue;
            }

            $matched = false;
            foreach ($markers as $pattern => $fixedHeading) {
                if (!preg_match($pattern, $text, $m)) {
                    continue;
                }
                $matched = true;
                if ($fixedHeading === null) {
                    $out[] = ['type' => 'heading', 'content' => trim($m[1])];
                } else {
                    $out[] = ['type' => 'heading', 'content' => $m[1]];
                    if (trim($m[2]) !== '') {
                        $out[] = ['type' => 'paragraph', 'content' => trim($m[2])];
                    }
                }
                break;
            }

            if (!$matched) {
                $out[] = $block;
            }
        }

        return $out;
    }

    /** Official sites named in the article, added to its sources box (never invented links). */
    public static function officialSources(string $text): array
    {
        $sites = [
            'hikorea'    => ['HiKorea (Korea Immigration Service)', 'https://www.hikorea.go.kr'],
            'gov24'      => ['Gov24 (정부24)', 'https://www.gov.kr'],
            'eps.go.kr'  => ['EPS (Employment Permit System)', 'https://www.eps.go.kr'],
            'moel'       => ['Ministry of Employment and Labor', 'https://www.moel.go.kr'],
            'immigration.go.kr' => ['Korea Immigration Service', 'https://www.immigration.go.kr'],
            'easylaw'    => ['Easy Law (찾기쉬운 생활법령정보)', 'https://www.easylaw.go.kr'],
            'korea-pass' => ['K-Pass', 'https://korea-pass.kr'],
        ];

        $haystack = mb_strtolower($text);
        $found = [];
        foreach ($sites as $needle => [$label, $url]) {
            if (str_contains($haystack, $needle)) {
                $found[] = ['label' => $label, 'url' => $url];
            }
        }
        return $found;
    }

    /**
     * A topic with no section of its own, whose post the Topics rules did not file either,
     * gets a section named after the topic: the existing one if there is one, else a new one.
     */
    private function sectionForTopic(AiPostTopic $topic): ?int
    {
        $slug = Str::slug($topic->keyword) ?: 'ai-topic-' . $topic->id;
        $category = Category::where('slug', $slug)->orWhere('name_en', $topic->keyword)->first()
            ?? Category::create([
                'slug'       => $slug,
                'name_en'    => Str::limit($topic->keyword, 80, ''),
                'name_ne'    => Str::limit($topic->keyword, 80, ''),
                'sort_order' => (int) Category::max('sort_order') + 1,
                'is_active'  => true,
                'who_can_post' => 'everyone',
            ]);

        $topic->update(['category_id' => $category->id]);
        return $category->id;
    }

    private function generatePost(AiPostTopic $topic, string $context, array $sources, string $lang, int $authorId): void
    {
        $isNepali = $lang === 'ne';
        $langLabel = $isNepali ? 'Nepali (Devanagari script)' : 'English';
        $rules = $this->writerRules($isNepali);

        // The topic's own writing instructions, and recent titles so a twice-a-day topic doesn't repeat itself.
        if (filled($topic->instructions)) {
            $rules = "Instructions for this topic:\n" . trim($topic->instructions) . "\n\n" . $rules;
        }
        $recent = Post::where('category_id', $topic->category_id)
            ->where('sources', 'like', '%"label":"AI generated"%')
            ->where('created_at', '>=', now()->subDays(30))
            ->latest()->limit(15)->pluck('title');
        if ($topic->category_id && $recent->isNotEmpty()) {
            $rules .= "\n\nThese titles were already written; choose a different sub-topic or angle:\n- " . $recent->implode("\n- ");
        }

        $pollBlock = $topic->attach_poll
            ? ($isNepali
                ? "\nPOLL_QUESTION: [यो लेखसँग सम्बन्धित छोटो, एक-वाक्यको सर्वेक्षण प्रश्न]\nPOLL_OPTIONS:\n- [विकल्प १]\n- [विकल्प २]\n- [विकल्प ३ (ऐच्छिक)]"
                : "\nPOLL_QUESTION: [a short, one-sentence poll question related to this article]\nPOLL_OPTIONS:\n- [option 1]\n- [option 2]\n- [option 3 (optional)]")
            : '';

        $prompt = $isNepali
            ? "तपाईं एक नेपाली पत्रकार हुनुहुन्छ। निम्न विषयमा नेपाली भाषामा (देवनागरी लिपिमा) एउटा जानकारीमूलक लेख लेख्नुहोस्:\n\nविषय: {$topic->keyword}\n\nसन्दर्भ जानकारी:\n{$context}\n\nकृपया यो ढाँचामा जवाफ दिनुहोस्:\nSHIRSHAK: [लेखको शीर्षक]\nSARAMSH: [2-3 वाक्यको सारांश]\nLEKH:\n[पूरा लेख, कम्तीमा 400 शब्द, अनुच्छेदमा विभाजित]\nPRASHNA_UTTAR:\nQ: [पाठकले सोध्ने प्रश्न १]\nA: [जवाफ]\nQ: [प्रश्न २]\nA: [जवाफ]{$pollBlock}\nTAGS: [3-5 ट्याग, अल्पविरामले छुट्याइएका]\n\n{$rules}"
            : "You are a professional journalist. Write an informative article in English about the following topic:\n\nTopic: {$topic->keyword}\n\nContext from recent news:\n{$context}\n\nRespond in this exact format:\nTITLE: [Article title]\nEXCERPT: [2-3 sentence summary]\nBODY:\n[Full article, minimum 400 words, divided into paragraphs]\nFAQ:\nQ: [A question readers would ask]\nA: [Answer]\nQ: [Second question]\nA: [Answer]{$pollBlock}\nTAGS: [3-5 tags, comma separated]\n\n{$rules}";

        $generated = $this->callGemini($prompt);
        if (!$generated) {
            $this->warn("  Failed to generate {$langLabel} post for [{$topic->keyword}]");
            return;
        }

        $parsed = AiArticleParser::parse($generated, $isNepali);
        if (!$parsed['title']) {
            $this->warn("  Could not parse response for [{$topic->keyword}] ({$langLabel})");
            return;
        }

        $slug = (Str::slug($parsed['title']) ?: 'ai-post') . '-' . Str::random(5);

        $post = Post::create([
            'uuid'          => (string) Str::uuid(),
            'author_id'     => $authorId,
            // A topic with no fixed category is left uncategorized here and filed the
            // same way a human-composed post is: by the Topics word/hashtag rules.
            'category_id'   => $topic->category_id,
            'slug'          => $slug,
            'title'         => $parsed['title'],
            'excerpt'       => $parsed['excerpt'],
            'body'          => $this->structureBlocks($this->textToBlocks($parsed['body'], true)),
            'status'        => 'draft',
            'post_format'   => 'article',
            'seo_title'     => Str::limit($parsed['title'], 157),
            'seo_desc'      => Str::limit($parsed['excerpt'] ?: $parsed['title'], 317),
            'sources'       => array_values(array_merge(
                $sources ?: [['label' => 'AI generated', 'url' => $topic->rss_source ?: '']],
                $this->officialSources($parsed['body'])
            )),
            'article_faq'   => $parsed['faq'] ?: null,
            'published_at'  => null,
            'thumbnail_url' => $this->makeImages ? $this->generateImage($parsed['title'], $topic->keyword) : null,
        ]);

        $this->syncTags($post, implode(',', $parsed['tags']));

        // Same order as the human composer: tags are synced first so hashtag-based
        // topic rules (not just word rules) have something to match against.
        if (!$post->category_id && app(Topics::class)->settings()['file_new_posts']) {
            app(Topics::class)->fileByRules($post);
        }

        if (!$post->fresh()->category_id) {
            $post->update(['category_id' => $this->sectionForTopic($topic)]);
        }

        if ($topic->attach_poll && $parsed['poll']) {
            $this->attachPoll($post, $parsed['poll'], $authorId);
        }

        $this->info("  Created {$langLabel} draft: {$parsed['title']}");
    }

    /**
     * Creates the Poll + options and appends the [poll:id] shortcode block to the draft's
     * body — the same shortcode an admin would type by hand (Admin > Polls). Reviewed and
     * published together with the post, since the shortcode only renders once the post does.
     */
    private function attachPoll(Post $post, array $pollData, int $authorId): void
    {
        $poll = Poll::create([
            'post_id'     => $post->id,
            'category_id' => $post->category_id,
            'author_id'   => $authorId,
            'question'    => $pollData['question'],
        ]);

        foreach ($pollData['options'] as $option) {
            $poll->options()->create(['text' => $option, 'votes_count' => 0]);
        }

        $body = $post->body;
        $body[] = ['type' => 'paragraph', 'content' => "[poll:{$poll->id}]"];
        $post->update(['body' => $body]);
    }

    private function callGemini(string $prompt): ?string
    {
        return app(\App\Services\GeminiClient::class)->generateText($prompt, $this->geminiKey, $this->geminiModel);
    }

    /** Makes a featured image with Gemini and saves it under public/uploads/posts. Null when it fails. */
    private function generateImage(string $title, string $keyword): ?string
    {
        $prompt = "A wide editorial featured image for a news article titled \"{$title}\" about {$keyword}, "
            . 'for Nepali readers living in South Korea. Realistic, warm light, no text, no letters, no logos.';

        $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . self::IMAGE_MODEL . ":generateContent";
        $ch  = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
            // The key goes in a header, not the address, so it never lands in a log.
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'x-goog-api-key: ' . $this->geminiKey],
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
            // cover() crops to exactly 1200x675, centered, instead of scaleDown() which only
            // shrinks proportionally — Gemini's images aren't always 16:9, so this keeps the
            // subject centered in the thumbnail regardless of what aspect ratio came back.
            (new ImageManager(new Driver()))->decode($bytes)->cover(1200, 675)->encodeUsingFormat(Format::WEBP, quality: 80)->save($dir . '/' . $filename);
        } catch (\Throwable $e) {
            $this->warn('  Could not save the image: ' . $e->getMessage());
            return null;
        }

        return '/uploads/posts/' . $filename;
    }

    /**
     * Returns the text context to put in the prompt, plus the real article links
     * (not just the feed's own URL) to save as the post's sources.
     */
    private function fetchRssItems(?string $rssUrl, string $keyword): array
    {
        $fallback = ['context' => "Write based on your knowledge of: {$keyword}", 'sources' => []];
        if (!$rssUrl) return $fallback;

        $ch = curl_init($rssUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 15,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'Mozilla/5.0 (compatible; nkhoj-bot/1.0)',
        ]);
        $xml = curl_exec($ch);
        curl_close($ch);

        if (!$xml) return $fallback;

        // Parse RSS items (suppress XML errors for malformed feeds)
        libxml_use_internal_errors(true);
        $feed  = simplexml_load_string($xml);
        libxml_clear_errors();

        if (!$feed) return $fallback;

        $items   = $feed->channel->item ?? $feed->entry ?? [];
        $context = '';
        $sources = [];
        $count   = 0;

        foreach ($items as $item) {
            if ($count >= 5) break;
            $title       = (string)($item->title ?? '');
            $description = strip_tags((string)($item->description ?? $item->summary ?? ''));
            // RSS gives the link as text; Atom gives it as a <link href="..."> attribute.
            $link = (string)($item->link ?? '');
            if ($link === '' && isset($item->link['href'])) $link = (string) $item->link['href'];
            if (!$title) continue;
            $context .= "- {$title}: " . Str::limit($description, 200) . "\n";
            if ($link) $sources[] = ['label' => $title, 'url' => $link];
            $count++;
        }

        return [
            'context' => $context ?: "Write based on your knowledge of: {$keyword}",
            'sources' => $sources,
        ];
    }

    private function getSettings(): array
    {
        return app(SiteSettingsService::class)->get();
    }
}
