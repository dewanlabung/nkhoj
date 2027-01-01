<?php

namespace App\Services;

/**
 * Parses the raw text Gemini returns for an AI-drafted question into the same field
 * shape the human "Ask" composer saves (QuestionController::store). Pure, no I/O — same
 * role AiArticleParser/AiRecipeParser play for their modules.
 */
class AiQuestionParser
{
    public static function parse(string $text, bool $isNepali): array
    {
        $titleKey   = $isNepali ? 'SHIRSHAK' : 'TITLE';
        $contentKey = $isNepali ? 'BIBARAN' : 'CONTENT';

        preg_match("/{$titleKey}:\s*(.+)/u", $text, $titleMatch);
        preg_match("/{$contentKey}:\s*(.+?)(?:TAGS:|$)/su", $text, $contentMatch);
        preg_match('/TAGS:\s*(.+)/u', $text, $tagsMatch);

        return [
            'title'   => AiArticleParser::clean($titleMatch[1] ?? ''),
            'content' => AiArticleParser::cleanBody($contentMatch[1] ?? ''),
            'tags'    => array_values(array_filter(array_map(fn ($t) => trim($t, " \t#[]"), explode(',', $tagsMatch[1] ?? '')))),
        ];
    }
}
