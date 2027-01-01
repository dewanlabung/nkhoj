<?php

namespace App\Services;

use App\Domains\Blog\Models\Comment;

/**
 * Admin-only: drafts a short suggested reply to a comment with Gemini. The draft only ever
 * fills the admin's own reply box — it is never posted automatically, so a reply that goes
 * out always carries the admin's own account and the admin's own review, exactly like any
 * other reply they write by hand.
 */
class CommentReplySuggester
{
    public function __construct(private GeminiClient $gemini) {}

    public function suggest(Comment $comment, string $apiKey, string $model): string
    {
        $raw = $this->gemini->generateText($this->buildPrompt($comment), $apiKey, $model, 1024);
        if (!$raw) {
            throw new \RuntimeException('Gemini did not return a usable response.');
        }
        return trim(AiArticleParser::clean($raw));
    }

    private function buildPrompt(Comment $comment): string
    {
        $isNepali = (bool) preg_match('/\p{Devanagari}/u', $comment->body);
        $lang = $isNepali ? 'Nepali (Devanagari script)' : 'English';
        $postTitle = $comment->post?->title ?? '';

        return <<<PROMPT
You are drafting a short reply for a moderator to review, edit and post themselves on a Nepali
community site for migrant workers in Korea. Respond only in {$lang}, in plain text — no
markdown, no HTML, no quotation marks around the reply, no signature. Write one short, warm,
helpful reply (1-3 sentences). Do not invent any visa rule, fee, deadline or fact that is not
already in the comment below; if the comment asks something you cannot answer from it alone,
write a reply that acknowledges the question and suggests checking an official source, instead
of guessing.

POST TITLE: {$postTitle}
COMMENT TO REPLY TO: {$comment->body}

Reply:
PROMPT;
    }
}
