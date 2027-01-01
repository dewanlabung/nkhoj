<?php

namespace App\Services;

use App\Domains\Blog\Models\Post;
use App\Support\TrustedHtml;
use Illuminate\Support\Str;

/**
 * Admin-triggered, per-post: asks Gemini to reformat an existing post's own body into proper
 * HTML and fill in whatever it's missing (SEO title/desc, FAQ, Sources) — strictly from facts
 * already in that post, never inventing new ones. Used from Admin > Posts ("Complete with AI")
 * and Admin > AI Content, reusing the same Gemini key/model as ai:generate-posts.
 */
class PostContentCompleter
{
    public function __construct(private GeminiClient $gemini) {}

    public function complete(Post $post, string $apiKey, string $model): array
    {
        $raw = $this->gemini->generateText($this->buildPrompt($post), $apiKey, $model, 8192);
        if (!$raw) {
            throw new \RuntimeException('Gemini did not return a usable response.');
        }
        return $this->parse($raw);
    }

    /**
     * Runs complete()/applyTo() over up to $limit posts missing SEO/FAQ/sources, so one call
     * (a button click or a scheduled run) can't run away. Shared by the admin "Complete All
     * Flagged" button and the ai:complete-posts scheduled command.
     *
     * @return array{done: int, failed: int, total: int}
     */
    public function completeFlagged(string $apiKey, string $model, int $limit = 20): array
    {
        $posts = Post::where(function ($q) {
            $q->whereNull('seo_title')->orWhere('seo_title', '')
                ->orWhereNull('seo_desc')->orWhere('seo_desc', '')
                ->orWhereNull('sources')->orWhere('sources', '[]')
                ->orWhereNull('article_faq')->orWhere('article_faq', '[]');
        })->limit($limit)->get();

        $done = 0;
        $failed = 0;
        foreach ($posts as $post) {
            try {
                $this->applyTo($post, $this->complete($post, $apiKey, $model));
                $done++;
            } catch (\Throwable $e) {
                $failed++;
            }
        }

        return ['done' => $done, 'failed' => $failed, 'total' => $posts->count()];
    }

    public function applyTo(Post $post, array $data): void
    {
        $update = [];
        if ($data['seo_title'] !== '') {
            $update['seo_title'] = Str::limit($data['seo_title'], 155, '');
        }
        if ($data['seo_desc'] !== '') {
            $update['seo_desc'] = Str::limit($data['seo_desc'], 315, '');
        }
        if ($data['body'] !== '') {
            $update['body'] = [['type' => 'html', 'content' => TrustedHtml::sanitize($data['body'])]];
        }
        if ($data['article_faq']) {
            $update['article_faq'] = $data['article_faq'];
        }
        if ($data['sources']) {
            $update['sources'] = $data['sources'];
        }
        if ($update) {
            $post->update($update);
        }
    }

    private function buildPrompt(Post $post): string
    {
        $isNepali = (bool) preg_match('/\p{Devanagari}/u', $post->title . ' ' . $post->excerpt);
        $lang     = $isNepali ? 'Nepali (Devanagari script)' : 'English';
        $bodyText = $this->plainBody($post);

        $accuracy = 'Do not invent any new facts, numbers, dates, fees, laws, or sources that are not already '
            . 'in the article below. If the article does not clearly name a source for a claim, write NONE for '
            . 'SOURCES rather than guessing one.';

        return <<<PROMPT
You are a careful editor cleaning up one existing article for a Nepali community website read mostly by
Nepali migrants in South Korea. Respond entirely in {$lang}. {$accuracy}

ARTICLE TITLE: {$post->title}
ARTICLE EXCERPT: {$post->excerpt}
ARTICLE BODY:
{$bodyText}

Respond in exactly this format, with no extra commentary before or after it:
SEO_TITLE: [a single line, 50-60 characters, for a Google search result title]
SEO_DESC: [a single line, 140-155 characters, for a Google search result snippet]
BODY:
[the article body, reformatted as semantic HTML using only <h2>, <p>, <ul>, <ol>, <li>, <strong>, <em>, <a href="...">. Keep every fact from the original body — do not shorten, summarize or drop content, only reformat and lightly polish the language.]
FAQ:
Q: [a question a reader of this exact article would ask]
A: [the answer, using only facts already in the article]
Q: [a second question]
A: [answer]
Q: [a third question]
A: [answer]
SOURCES:
[one per line, exactly as "Label | URL" when the article already names or links a source with a URL, or just "Label" when it only names an organization with no URL; write NONE if the article names no source at all]
PROMPT;
    }

    private function plainBody(Post $post): string
    {
        if (!is_array($post->body)) {
            return strip_tags((string) $post->body);
        }
        return collect($post->body)->pluck('content')->filter(fn ($c) => is_string($c))->implode("\n");
    }

    private function parse(string $text): array
    {
        preg_match('/SEO_TITLE:\s*(.+)/u', $text, $m1);
        preg_match('/SEO_DESC:\s*(.+)/u', $text, $m2);
        preg_match('/BODY:\s*(.+?)(?:\nFAQ:|$)/su', $text, $m3);
        preg_match('/FAQ:\s*(.+?)(?:\nSOURCES:|$)/su', $text, $m4);
        preg_match('/SOURCES:\s*(.+)/su', $text, $m5);

        $faqBlock     = trim($m4[1] ?? '');
        $sourcesBlock = trim($m5[1] ?? '');

        $faq = [];
        if (preg_match_all('/Q:\s*(.+?)\s*A:\s*(.+?)(?=\n\s*Q:|$)/su', $faqBlock, $faqMatches, PREG_SET_ORDER)) {
            foreach ($faqMatches as $match) {
                $q = trim($match[1]);
                $a = trim($match[2]);
                if ($q !== '' && $a !== '') {
                    $faq[] = ['q' => $q, 'a' => $a];
                }
            }
        }

        $sources = [];
        if (strtoupper($sourcesBlock) !== 'NONE' && $sourcesBlock !== '') {
            foreach (preg_split('/\r?\n/', $sourcesBlock) as $line) {
                $line = trim($line, " \t-•");
                if ($line === '' || strtoupper($line) === 'NONE') {
                    continue;
                }
                [$label, $url] = array_pad(explode('|', $line, 2), 2, null);
                $label = trim((string) $label);
                $url   = $url !== null ? trim($url) : null;
                if ($label !== '') {
                    $sources[] = $url ? ['label' => $label, 'url' => $url] : ['label' => $label];
                }
            }
        }

        return [
            'seo_title'   => trim(str_replace(['**', '__'], '', $m1[1] ?? '')),
            'seo_desc'    => trim(str_replace(['**', '__'], '', $m2[1] ?? '')),
            'body'        => trim($m3[1] ?? ''),
            'article_faq' => $faq,
            'sources'     => $sources,
        ];
    }
}
