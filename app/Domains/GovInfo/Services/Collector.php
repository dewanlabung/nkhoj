<?php

namespace App\Domains\GovInfo\Services;

use App\Domains\GovInfo\Models\CollectedArticle;
use App\Domains\GovInfo\Models\CollectionLog;
use App\Domains\GovInfo\Models\InformationSource;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Fetches one source and stores what is new. Nothing here publishes anything. */
class Collector
{
    public function __construct(private SafeFetcher $fetcher, private FeedParser $parser) {}

    public static function supports(InformationSource $source): bool
    {
        return in_array($source->adapter, ['rss', 'atom'], true) && (bool) $source->endpoint_url;
    }

    /**
     * Fetch and read without saving any notice. Marks the source verified or failed.
     *
     * @return string[] a few titles found
     */
    public function test(InformationSource $source): array
    {
        try {
            $items = $this->read($source, [])[0];
            if (!$items) {
                throw new FetchException('The feed was read but has no items.');
            }
        } catch (FetchException $e) {
            $source->forceFill(['verification_status' => 'failed', 'last_checked_at' => now(), 'last_error' => $e->getMessage()])->save();
            $this->log($source, 'test', 'failed', ['http_status' => $e->status, 'message' => $e->getMessage()]);
            throw $e;
        }
        $source->forceFill(['verification_status' => 'verified', 'last_checked_at' => now(), 'last_error' => null, 'consecutive_failures' => 0])->save();
        $this->log($source, 'test', 'success', ['found' => count($items)]);

        return array_column(array_slice($items, 0, 3), 'title');
    }

    public function collect(InformationSource $source, string $trigger = 'schedule'): CollectionLog
    {
        $lock = Cache::lock("gov-collect:{$source->id}", 120);
        if (!$lock->get()) {
            return $this->log($source, $trigger, 'skipped', ['message' => 'Already being collected.']);
        }

        try {
            $conditional = array_filter(['If-None-Match' => $source->etag, 'If-Modified-Since' => $source->last_modified]);
            [$items, $response] = $this->read($source, $conditional);
            $counts = $this->store($source, $items);

            $source->forceFill([
                'last_checked_at' => now(), 'last_success_at' => now(), 'last_error' => null, 'consecutive_failures' => 0,
                'verification_status' => 'verified',
                'etag' => Str::limit((string) ($response['etag'] ?? $source->etag), 250, '') ?: null,
                'last_modified' => Str::limit((string) ($response['last_modified'] ?? $source->last_modified), 95, '') ?: null,
            ])->save();

            return $this->log($source, $trigger, 'success', ['http_status' => $response['status'], 'found' => count($items)] + $counts);
        } catch (\Throwable $e) {
            if (!$e instanceof FetchException) {
                report($e);
            }
            $message = $e instanceof FetchException ? $e->getMessage() : 'Unexpected error while collecting. See the server log.';
            $source->forceFill([
                'last_checked_at' => now(), 'last_error' => $message,
                'consecutive_failures' => min(1000, $source->consecutive_failures + 1),
            ])->save();

            return $this->log($source, $trigger, 'failed', ['http_status' => $e instanceof FetchException ? $e->status : null, 'message' => $message]);
        } finally {
            $lock->release();
        }
    }

    private function read(InformationSource $source, array $headers): array
    {
        if (!self::supports($source)) {
            throw new FetchException('Only RSS and Atom sources with an address can be collected so far.');
        }
        $hosts = array_filter([parse_url($source->endpoint_url, PHP_URL_HOST), parse_url($source->source_url, PHP_URL_HOST)]);
        $response = $this->fetcher->get($source->endpoint_url, array_values($hosts), $headers);

        return [$response['status'] === 304 ? [] : $this->parser->parse($response['body'], $source->endpoint_url), $response];
    }

    private function store(InformationSource $source, array $items): array
    {
        $counts = ['added' => 0, 'changed' => 0, 'duplicates' => 0];

        foreach ($items as $item) {
            $external = hash('sha256', $item['id']);
            $content = hash('sha256', preg_replace('/\s+/u', ' ', mb_strtolower($item['title'] . "\n" . $item['body'])));
            $urlHash = $item['url'] ? hash('sha256', self::canonical($item['url'])) : null;

            DB::transaction(function () use ($source, $item, $external, $content, $urlHash, &$counts) {
                $article = CollectedArticle::where('source_id', $source->id)->where('external_hash', $external)->lockForUpdate()->first();

                if ($article) {
                    if ($article->content_hash === $content) {
                        return;
                    }
                    $article->update([
                        'title' => $item['title'], 'body' => $item['body'], 'content_hash' => $content,
                        'version' => $article->version + 1, 'status' => 'changed',
                    ]);
                    $counts['changed']++;
                } else {
                    // The same page, or the same long text, already collected from somewhere.
                    $original = CollectedArticle::whereNull('duplicate_of')
                        ->where(function ($w) use ($urlHash, $content, $item) {
                            $w->whereRaw('1 = 0');
                            if ($urlHash) {
                                $w->orWhere('url_hash', $urlHash);
                            }
                            if (mb_strlen($item['body']) >= 80) {
                                $w->orWhere('content_hash', $content);
                            }
                        })->value('id');
                    $article = CollectedArticle::create([
                        'source_id' => $source->id, 'external_hash' => $external, 'url' => $item['url'], 'url_hash' => $urlHash,
                        'title' => $item['title'], 'body' => $item['body'], 'published_at' => $item['published_at'],
                        'content_hash' => $content, 'version' => 1, 'status' => $original ? 'duplicate' : 'new', 'duplicate_of' => $original,
                    ]);
                    $counts[$original ? 'duplicates' : 'added']++;
                }
                $article->versions()->create([
                    'version' => $article->version, 'title' => $item['title'], 'body' => $item['body'], 'content_hash' => $content,
                ]);
            });
        }

        return $counts;
    }

    /** The same page written two ways: drop fragments, session ids and tracking, and sort the rest. */
    public static function canonical(string $url): string
    {
        $parts = parse_url(preg_replace('/;jsessionid=[^?#]*/i', '', $url)) ?: [];
        parse_str($parts['query'] ?? '', $query);
        $query = array_filter($query, fn ($key) => !preg_match('/^(utm_|fbclid$|gclid$|jsessionid$)/i', (string) $key), ARRAY_FILTER_USE_KEY);
        ksort($query);

        return strtolower($parts['host'] ?? '') . ($parts['path'] ?? '/') . ($query ? '?' . http_build_query($query) : '');
    }

    private function log(InformationSource $source, string $trigger, string $status, array $data = []): CollectionLog
    {
        return CollectionLog::create(['source_id' => $source->id, 'trigger' => $trigger, 'status' => $status] + $data);
    }
}
