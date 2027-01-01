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

    /** Tags a post body may use. Anything else is removed, keeping the words inside it. */
    private const TAGS = ['a', 'abbr', 'b', 'blockquote', 'br', 'caption', 'code', 'div', 'em', 'figcaption', 'figure',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'hr', 'i', 'img', 'li', 'mark', 'ol', 'p', 'pre', 's', 'small', 'span',
        'strong', 'sub', 'sup', 'table', 'tbody', 'td', 'tfoot', 'th', 'thead', 'tr', 'u', 'ul'];

    /** Removed together with everything inside them. */
    private const DROPPED = ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'template', 'noscript', 'form'];

    private const ATTRIBUTES = ['href', 'src', 'alt', 'title', 'class', 'width', 'height', 'colspan', 'rowspan', 'loading', 'target', 'rel'];

    /** An allow list applied to the parsed page, so unusual spellings cannot slip past it. */
    public static function sanitize(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        $doc = new \DOMDocument();
        $before = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body) {
            return '';
        }
        self::clean($body);

        $out = '';
        foreach ($body->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }

        return $out;
    }

    private static function clean(\DOMNode $parent): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node instanceof \DOMText && !$node instanceof \DOMCdataSection) {
                continue;
            }
            if (!$node instanceof \DOMElement || in_array(strtolower($node->nodeName), self::DROPPED, true)) {
                $parent->removeChild($node);
                continue;
            }

            self::clean($node);

            if (!in_array(strtolower($node->nodeName), self::TAGS, true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }
                $parent->removeChild($node);
                continue;
            }

            foreach (iterator_to_array($node->attributes) as $attribute) {
                $name = strtolower($attribute->nodeName);
                if (!in_array($name, self::ATTRIBUTES, true)) {
                    $node->removeAttributeNode($attribute);
                } elseif (in_array($name, ['href', 'src'], true) && !self::safeUrl($attribute->value)) {
                    $node->setAttribute($name, '#');
                }
            }
        }
    }

    /** Relative links, web addresses, mail and phone only. */
    private static function safeUrl(string $url): bool
    {
        $url = preg_replace('/[\x00-\x20]+/', '', $url);

        return !preg_match('/^[a-z][a-z0-9+.\-]*:/i', $url) || preg_match('/^(https?|mailto|tel):/i', $url) === 1;
    }
}
