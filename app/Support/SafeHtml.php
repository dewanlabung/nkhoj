<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/** Keeps simple formatting from the rich editor and drops everything that can run code. */
class SafeHtml
{
    private const TAGS = ['p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'a', 'ul', 'ol', 'li', 'blockquote', 'h3', 'h4', 'img'];
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'template', 'noscript', 'svg', 'math'];

    public static function clean(?string $html): string
    {
        if (trim((string) $html) === '') {
            return '';
        }

        $doc = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementsByTagName('div')->item(0);
        if (!$root) {
            return '';
        }
        self::walk($root);

        $out = '';
        foreach ($root->childNodes as $child) {
            $out .= $doc->saveHTML($child);
        }
        return trim($out);
    }

    /** The same content as one line of plain text, for notifications and the apps. */
    public static function text(?string $html): string
    {
        $spaced = preg_replace('#<(br|/p|/li|/h3|/h4|/blockquote)\b[^>]*>#i', '$0 ', self::clean($html));

        return trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($spaced), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_TEXT_NODE) {
                continue;
            }
            if (!$child instanceof DOMElement || in_array(strtolower($child->nodeName), self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }

            self::walk($child);
            $tag = strtolower($child->nodeName);

            if (!in_array($tag, self::TAGS, true)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            self::attributes($child, $tag);
        }
    }

    private static function attributes(DOMElement $el, string $tag): void
    {
        $keep = [];
        $href = trim($el->getAttribute('href'));
        $src = trim($el->getAttribute('src'));

        if ($tag === 'a' && preg_match('#^(https?://|mailto:|/(?![/\\\\]))#i', $href)) {
            $keep = ['href' => $href, 'rel' => 'noopener'];
        }
        if ($tag === 'img' && preg_match('#^(https?://|/(?![/\\\\]))#i', $src)) {
            $keep = ['src' => $src, 'alt' => $el->getAttribute('alt'), 'loading' => 'lazy'];
        }
        if (preg_match('/text-align:\s*(left|center|right|justify)/i', $el->getAttribute('style'), $m)) {
            $keep['style'] = 'text-align: ' . strtolower($m[1]) . ';';
        }

        foreach (iterator_to_array($el->attributes) as $attribute) {
            $el->removeAttribute($attribute->nodeName);
        }
        foreach ($keep as $name => $value) {
            $el->setAttribute($name, $value);
        }
        if ($tag === 'img' && !$el->hasAttribute('src')) {
            $el->parentNode->removeChild($el);
        }
    }
}
