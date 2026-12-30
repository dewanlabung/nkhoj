<?php

namespace App\Support;

/**
 * Body HTML is only ever accepted from editor/admin authors (see SavesPostContent::textToBlocks),
 * the same `unfiltered_html` trust boundary WordPress draws for Editors+. This still strips the
 * handful of tags/attributes that would run script in a reader's browser, as defense in depth —
 * both when an author saves it and again right before it's echoed unescaped on the post page.
 */
class TrustedHtml
{
    /** A string is treated as an HTML article body, not plain text, once it uses real block tags. */
    public static function looksLikeHtml(string $text): bool
    {
        return (bool) preg_match('/<\/?(h[1-6]|p|div|ul|ol|li|table|blockquote|figure)[\s>]/i', $text);
    }

    public static function sanitize(string $html): string
    {
        // Drop tags that execute code outright, content included.
        $html = preg_replace('/<(script|style|iframe|object|embed)\b[^>]*>.*?<\/\1>/is', '', $html);
        $html = preg_replace('/<(script|style|iframe|object|embed)\b[^>]*\/?>/is', '', $html);

        // Strip event-handler attributes (onclick=, onerror=, ...) in either quote style.
        $html = preg_replace('/\s+on[a-z]+\s*=\s*"[^"]*"/i', '', $html);
        $html = preg_replace('/\s+on[a-z]+\s*=\s*\'[^\']*\'/i', '', $html);

        // Neutralize javascript:/data: URLs in href/src.
        $html = preg_replace('/(href|src)\s*=\s*"\s*(javascript|data):[^"]*"/i', '$1="#"', $html);
        $html = preg_replace('/(href|src)\s*=\s*\'\s*(javascript|data):[^\']*\'/i', '$1=\'#\'', $html);

        return $html;
    }
}
