<?php

namespace App\Domains\GovInfo\Services;

use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use DOMXPath;

/** Reads RSS 2.0, RSS 1.0 and Atom. Everything in a feed is untrusted text. */
class FeedParser
{
    public const MAX_ITEMS = 50;

    /** @return array<int, array{id:string, url:?string, title:string, body:string, published_at:?Carbon}> */
    public function parse(string $xml, string $feedUrl): array
    {
        // A document type is how XML attacks are written, and no real feed needs one.
        if (stripos($xml, '<!DOCTYPE') !== false || stripos($xml, '<!ENTITY') !== false) {
            throw new FetchException('The feed contains a document type, which is not accepted.');
        }
        $doc = new DOMDocument();
        $before = libxml_use_internal_errors(true);
        $ok = $xml !== '' && $doc->loadXML(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', ltrim($xml, "\xEF\xBB\xBF \t\r\n")), LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($before);

        $root = $ok ? strtolower($doc->documentElement->localName) : '';
        if (!in_array($root, ['rss', 'feed', 'rdf'], true)) {
            throw new FetchException('This address did not return an RSS or Atom feed.');
        }

        $items = [];
        $nodes = (new DOMXPath($doc))->query('//*[local-name()="item" or local-name()="entry"]');
        foreach ($nodes as $node) {
            $title = $this->plain($this->first($node, ['title']), 500);
            if ($title === '') {
                continue;
            }
            $url = $this->link($node, $feedUrl);
            $date = $this->first($node, ['pubDate', 'published', 'date', 'updated', 'pubdate', 'regDate']);
            $items[] = [
                'id' => $this->first($node, ['guid', 'id']) ?: ($url ?: $title . '|' . $date),
                'url' => $url,
                'title' => $title,
                'body' => $this->plain($this->first($node, ['encoded', 'content', 'description', 'summary']), 20000),
                'published_at' => $this->date($date),
            ];
            if (count($items) >= self::MAX_ITEMS) {
                break;
            }
        }

        return $items;
    }

    private function first(DOMElement $item, array $names): string
    {
        foreach ($names as $name) {
            foreach ($item->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === $name && trim($child->textContent) !== '') {
                    return trim($child->textContent);
                }
            }
        }

        return '';
    }

    private function link(DOMElement $item, string $feedUrl): ?string
    {
        $link = '';
        foreach ($item->childNodes as $child) {
            if (!$child instanceof DOMElement || $child->localName !== 'link') {
                continue;
            }
            if ($child->hasAttribute('href')) {
                if (in_array($child->getAttribute('rel'), ['', 'alternate'], true)) {
                    $link = $child->getAttribute('href');
                    break;
                }
            } elseif (($link = trim($child->textContent)) !== '') {
                break;
            }
        }
        if ($link === '') {
            return null;
        }
        if (str_starts_with($link, '/') && !str_starts_with($link, '//')) {
            $link = 'https://' . parse_url($feedUrl, PHP_URL_HOST) . $link;
        }

        // Shown to readers as a link, so only web addresses.
        return preg_match('#^https?://[^\s<>"\']+$#i', $link) && strlen($link) <= 1000 ? $link : null;
    }

    private function plain(string $html, int $limit): string
    {
        $text = preg_replace('#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html);
        $text = preg_replace('#<(br|/p|/div|/li|/tr|/h\d)\b[^>]*>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace(['/[^\S\n]+/u', '/ ?\n[\n ]*/u'], [' ', "\n"], mb_scrub($text));

        return mb_substr(trim((string) $text), 0, $limit);
    }

    /** Only a date the source states. Korean feeds often leave out the zone, which means Korea time. */
    private function date(string $value): ?Carbon
    {
        if (!preg_match('/\d{4}|\d{1,2} [A-Za-z]{3}/', $value)) {
            return null;
        }
        try {
            $date = Carbon::parse($value, 'Asia/Seoul')->setTimezone(config('app.timezone'));
        } catch (\Throwable) {
            return null;
        }

        return $date->year >= 2000 && $date->lte(now()->addYear()) ? $date : null;
    }
}
