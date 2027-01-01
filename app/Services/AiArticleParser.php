<?php

namespace App\Services;

/**
 * Parses the raw text Gemini returns for an AI-generated article into the
 * same field shape the human post editor saves (title, excerpt, body, tags,
 * FAQ). Kept free of any HTTP/Eloquent so it can be unit tested directly.
 */
class AiArticleParser
{
    public static function parse(string $text, bool $isNepali): array
    {
        $titleKey   = $isNepali ? 'SHIRSHAK' : 'TITLE';
        $excerptKey = $isNepali ? 'SARAMSAH|SARAMSH' : 'EXCERPT';
        $bodyKey    = $isNepali ? 'LEKH' : 'BODY';
        $faqKey     = $isNepali ? 'PRASHNA_UTTAR' : 'FAQ';

        preg_match("/{$titleKey}:\s*(.+)/u", $text, $titleMatch);
        // Excerpt: from its key up to the body key (it used to run to the end of the answer).
        preg_match("/(?:{$excerptKey}):\s*(.+?)\s*(?:{$bodyKey}:|$)/su", $text, $excerptMatch);

        // Body: everything between BODY/LEKH: and FAQ: (or POLL_QUESTION:/TAGS: if there's no FAQ block)
        preg_match("/{$bodyKey}:\s*(.+?)(?:{$faqKey}:|POLL_QUESTION:|TAGS:|$)/su", $text, $bodyMatch);
        preg_match('/TAGS:\s*(.+)/u', $text, $tagsMatch);
        preg_match("/{$faqKey}:\s*(.+?)(?:POLL_QUESTION:|TAGS:|$)/su", $text, $faqMatch);

        return [
            'title'   => self::clean($titleMatch[1] ?? ''),
            'excerpt' => self::clean($excerptMatch[1] ?? ''),
            'body'    => self::cleanBody($bodyMatch[1] ?? $text),
            'tags'    => array_values(array_filter(array_map(fn ($t) => trim($t, " \t#[]"), explode(',', $tagsMatch[1] ?? '')))),
            'faq'     => self::parseFaq($faqMatch[1] ?? ''),
            'poll'    => self::parsePoll($text),
        ];
    }

    /**
     * Optional POLL_QUESTION:/POLL_OPTIONS: block, only present when the topic asked for
     * one. Null unless there's a question and at least 2 usable options — a poll with one
     * option (or none) would be meaningless to show.
     */
    private static function parsePoll(string $text): ?array
    {
        if (!preg_match('/POLL_QUESTION:\s*(.+?)(?:\nPOLL_OPTIONS:|$)/su', $text, $qMatch)) {
            return null;
        }
        if (!preg_match('/POLL_OPTIONS:\s*(.+?)(?:\nTAGS:|$)/su', $text, $oMatch)) {
            return null;
        }

        $question = self::clean($qMatch[1]);
        $options = [];
        foreach (preg_split('/\r?\n/', trim($oMatch[1])) as $line) {
            $line = self::clean(trim($line, " \t-•"));
            if ($line !== '') {
                $options[] = $line;
            }
        }
        $options = array_slice($options, 0, 6);

        if ($question === '' || count($options) < 2) {
            return null;
        }

        return ['question' => $question, 'options' => $options];
    }

    /**
     * Cleans each paragraph line without losing the line breaks that split the body
     * into paragraphs — unlike clean(), which is for single-line fields. Also used by
     * AiRecipeParser for the same reason.
     */
    public static function cleanBody(string $text): string
    {
        $lines = array_map(fn ($line) => self::clean($line), preg_split('/\r?\n/', trim($text)));
        return implode("\n", array_filter($lines, fn ($line) => $line !== ''));
    }

    /**
     * Q:/A: pairs, in whichever order Gemini answered. Walked line by line (not one
     * regex) so a question with no answer before the next "Q:" is dropped instead of
     * swallowing that next question into its own text.
     */
    private static function parseFaq(string $block): array
    {
        $pairs = [];
        $question = null;
        $buffer = null; // null = collecting nothing, 'q' = collecting a question, 'a' = collecting an answer

        foreach (preg_split('/\r?\n/', trim($block)) as $line) {
            if (preg_match('/^Q:\s*(.*)$/u', $line, $m)) {
                $question = $m[1];
                $buffer = 'q';
            } elseif (preg_match('/^A:\s*(.*)$/u', $line, $m)) {
                if ($buffer !== 'q' || $question === null) continue; // an answer with no pending question
                $q = self::clean($question);
                $a = self::clean($m[1]);
                if ($q !== '' && $a !== '') $pairs[] = ['q' => $q, 'a' => $a];
                $question = null;
                $buffer = null;
            } elseif ($buffer === 'q' && trim($line) !== '') {
                $question .= ' ' . $line; // a question that wrapped onto a second line
            }
        }

        return array_slice($pairs, 0, 5);
    }

    /** Strips Markdown emphasis and any literal HTML tags Gemini's "plain text" sometimes includes. */
    public static function clean(string $text): string
    {
        // Entities such as &lt;br&gt; or &nbsp; would otherwise show up as literal code.
        $text = str_replace(['\\n', '\\r'], ' ', $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\u{00A0}", ' ', $text);
        $text = preg_replace('#<\s*(br|/p|/div|/li|/h[1-6])\b[^>]*>#i', ' ', $text);
        $text = strip_tags($text);
        $text = str_replace(['**', '__', '###', '##'], '', $text);
        // After the markers, so removing one cannot leave a double space behind.
        $text = preg_replace('/[ \t]{2,}/u', ' ', $text);
        $text = preg_replace('/^\s*#+\s*/u', '', $text);
        return trim($text);
    }
}
