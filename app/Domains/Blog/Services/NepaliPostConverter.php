<?php

namespace App\Domains\Blog\Services;

use App\Domains\Blog\Commands\GenerateAiPost;
use App\Domains\Blog\Concerns\SavesPostContent;
use App\Models\Blog\Post;
use App\Services\AiArticleParser;
use App\Services\AiKeys;
use App\Services\GeminiClient;
use App\Services\Hashtags;
use App\Services\SiteSettingsService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Rewrites an English post as a Nepali one in the site's article style
 * (docs/AI_ARTICLE_STYLE.md), in place: same address, comments, reactions and
 * tags. The English text is kept in post_language_backups and can be put back.
 */
class NepaliPostConverter
{
    use SavesPostContent;

    /** Plain text of a post: title, summary and body. */
    public static function text(Post $post): string
    {
        $body = is_array($post->body)
            ? collect($post->body)->pluck('content')->filter(fn ($c) => is_string($c))->implode("\n")
            : (string) $post->body;

        return strip_tags($post->title . "\n" . $post->excerpt . "\n" . $body);
    }

    /** English when it has plenty of Latin letters and little Devanagari. */
    public static function isEnglish(Post $post): bool
    {
        $text = self::text($post);
        $devanagari = preg_match_all('/\p{Devanagari}/u', $text);
        $latin = preg_match_all('/[A-Za-z]/', $text);

        return $latin >= 20 && $devanagari < 0.2 * ($latin + $devanagari);
    }

    /** Converts one post. Returns null when it worked, else a short reason. */
    public function convert(Post $post): ?string
    {
        $key = AiKeys::get('gemini') ?? '';
        if ($key === '') {
            return 'No Gemini API key is set in Admin → AI Content → Settings.';
        }
        $model = GenerateAiPost::resolveModel(app(SiteSettingsService::class)->get()['gemini_model'] ?? null);

        $english = Str::limit(self::text($post), 12000, '');
        $prompt = "तलको अंग्रेजी लेखलाई कोरियामा बस्ने नेपालीहरूका लागि नेपाली भाषामा (देवनागरी लिपिमा) नयाँ लेखको रूपमा लेख्नुहोस्। "
            . "लेखमा भएका तथ्य मात्र प्रयोग गर्नुहोस्; नयाँ संख्या, मिति वा नियम नथप्नुहोस्।\n\n"
            . "अंग्रेजी लेख:\n{$english}\n\n"
            . "कृपया यो ढाँचामा जवाफ दिनुहोस्:\nSHIRSHAK: [लेखको शीर्षक]\nSARAMSH: [2-3 वाक्यको सारांश]\nLEKH:\n[पूरा लेख]\n"
            . "PRASHNA_UTTAR:\nQ: [प्रश्न १]\nA: [जवाफ]\nQ: [प्रश्न २]\nA: [जवाफ]\n"
            . "TAGS: [3-5 ट्याग, अल्पविरामले छुट्याइएका]\n"
            . "SEO_EN: [one English sentence of at most 150 characters with the main search words, for search engines]\n\n"
            . GenerateAiPost::writerRules(true);

        $answer = app(GeminiClient::class)->generateText($prompt, $key, $model);
        if (!$answer) {
            return 'Gemini gave no answer. Check the key and model in AI Content settings.';
        }

        $parsed = AiArticleParser::parse($answer, true);
        if ($parsed['title'] === '' || mb_strlen($parsed['body']) < 200) {
            return 'Gemini answered in an unexpected format, so nothing was changed.';
        }
        preg_match('/SEO_EN:\s*(.+)/u', $answer, $seo);
        $seoEnglish = AiArticleParser::clean($seo[1] ?? '');

        DB::transaction(function () use ($post, $parsed, $seoEnglish) {
            DB::table('post_language_backups')->insert([
                'post_id'       => $post->id,
                'title'         => $post->title,
                'excerpt'       => $post->excerpt,
                'body'          => json_encode($post->body, JSON_UNESCAPED_UNICODE),
                'seo_title'     => $post->seo_title,
                'seo_desc'      => $post->seo_desc,
                'article_faq'   => $post->article_faq ? json_encode($post->article_faq, JSON_UNESCAPED_UNICODE) : null,
                'thumbnail_url' => $post->thumbnail_url,
                'created_at'    => now(),
                'updated_at'    => now(),
            ]);

            $gist = $parsed['excerpt'] ?: $parsed['title'];
            $post->update([
                'title'       => Str::limit($parsed['title'], 290, ''),
                'excerpt'     => Str::limit($parsed['excerpt'], 490, ''),
                'body'        => GenerateAiPost::structureBlocks($this->textToBlocks($parsed['body'])),
                'seo_title'   => Str::limit($parsed['title'], 157),
                'seo_desc'    => Str::limit($seoEnglish !== '' ? Str::limit($gist, 160) . ' | ' . $seoEnglish : $gist, 317),
                'article_faq' => $parsed['faq'] ?: $post->article_faq,
                'sources'     => array_values(array_merge($post->sources ?? [], GenerateAiPost::officialSources($parsed['body']))),
            ]);

            // New Nepali tags are added; the old English ones stay, for English searches.
            $ids = [];
            foreach (array_merge($parsed['tags'], ['नेपालीइनकोरिया']) as $name) {
                if ($tag = Hashtags::findOrCreate($name)) {
                    $ids[] = $tag->id;
                }
            }
            $post->tags()->syncWithoutDetaching(array_unique($ids));
        });

        return null;
    }

    /** Puts back the English text from the latest backup. */
    public function restoreEnglish(Post $post): bool
    {
        $backup = DB::table('post_language_backups')->where('post_id', $post->id)->whereNull('restored_at')->latest('id')->first();
        if (!$backup) {
            return false;
        }

        $post->update([
            'title'         => $backup->title,
            'excerpt'       => $backup->excerpt,
            'body'          => json_decode((string) $backup->body, true),
            'seo_title'     => $backup->seo_title,
            'seo_desc'      => $backup->seo_desc,
            'article_faq'   => $backup->article_faq ? json_decode($backup->article_faq, true) : null,
            'thumbnail_url' => $backup->thumbnail_url,
        ]);
        DB::table('post_language_backups')->where('id', $backup->id)->update(['restored_at' => now(), 'updated_at' => now()]);

        return true;
    }
}
