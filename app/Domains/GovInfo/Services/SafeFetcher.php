<?php

namespace App\Domains\GovInfo\Services;

use App\Domains\GovInfo\Rules\SafeSourceUrl;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The only way this module reaches outside. It connects only to public addresses
 * on the source's own domain, checks every redirect, and limits size and time.
 */
class SafeFetcher
{
    public const AGENT = 'NKHOJ-Collector';
    public const MAX_BYTES = 3_000_000;
    private const MAX_REDIRECTS = 3;

    public function __construct(private HostResolver $resolver) {}

    /**
     * @param  string[]  $allowedHosts  names (and their subdomains) a request may go to
     * @return array{status:int, body:string, etag:?string, last_modified:?string}
     */
    public function get(string $url, array $allowedHosts, array $headers = [], bool $checkRobots = true): array
    {
        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $ip = $this->check($url, $allowedHosts);
            if ($checkRobots && !$this->robotsAllow($url, $allowedHosts)) {
                throw new FetchException('The site\'s robots.txt does not allow this address.');
            }
            $response = $this->request($url, $ip, $headers);
            $status = $response->status();

            if (in_array($status, [301, 302, 303, 307, 308], true)) {
                $url = $this->absolute($url, (string) $response->header('Location'));
                continue;
            }
            if ($status !== 304 && ($status < 200 || $status >= 300)) {
                throw new FetchException("The site answered with error $status.", $status);
            }
            $body = $response->body();
            if (strlen($body) > self::MAX_BYTES) {
                throw new FetchException('The response is too large.', $status);
            }

            return ['status' => $status, 'body' => $body, 'etag' => $response->header('ETag') ?: null, 'last_modified' => $response->header('Last-Modified') ?: null];
        }

        throw new FetchException('Too many redirects.');
    }

    /** Returns the address to connect to, or refuses. */
    private function check(string $url, array $allowedHosts): string
    {
        if (!SafeSourceUrl::allows($url)) {
            throw new FetchException('Only public https addresses can be fetched.');
        }
        $host = strtolower(rtrim(parse_url($url, PHP_URL_HOST), '.'));
        $mine = false;
        foreach ($allowedHosts as $allowed) {
            $allowed = preg_replace('/^www\./', '', strtolower($allowed));
            $mine = $mine || $host === $allowed || str_ends_with($host, '.' . $allowed);
        }
        if (!$mine) {
            throw new FetchException("The site redirected to another domain ($host).");
        }

        $addresses = $this->resolver->addresses($host);
        if (!$addresses) {
            throw new FetchException("The name $host could not be found.");
        }
        foreach ($addresses as $address) {
            if (!self::isPublicAddress($address)) {
                throw new FetchException("$host points to a private network address.");
            }
        }

        return $addresses[0];
    }

    public static function isPublicAddress(string $ip): bool
    {
        if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (str_contains($ip, ':')) {
            // Only ordinary global addresses; this leaves out IPv4-mapped and translation ranges.
            $first = hexdec(explode(':', $ip)[0] ?: '0');

            return $first >= 0x2000 && $first <= 0x3fff && !str_starts_with(strtolower($ip), '2002:');
        }
        $long = ip2long($ip);

        // Carrier-grade NAT (100.64.0.0/10) and multicast are not covered by the flags above.
        return ($long & 0xFFC00000) !== ip2long('100.64.0.0') && ($long & 0xF0000000) !== ip2long('224.0.0.0');
    }

    private function request(string $url, string $ip, array $headers)
    {
        $host = parse_url($url, PHP_URL_HOST);
        try {
            return Http::withHeaders($headers + ['User-Agent' => self::AGENT . '/1.0 (+' . config('app.url') . ')'])
                ->connectTimeout(8)->timeout(20)
                ->withOptions([
                    'allow_redirects' => false,
                    'progress' => function ($total, $received) {
                        if ($total > self::MAX_BYTES || $received > self::MAX_BYTES) {
                            throw new FetchException('The response is too large.');
                        }
                    },
                    // Connect to the address that was checked, so the name cannot change in between.
                    'curl' => [CURLOPT_RESOLVE => ["$host:443:" . (str_contains($ip, ':') ? "[$ip]" : $ip)]],
                ])->get($url);
        } catch (FetchException $e) {
            throw $e;
        } catch (\Throwable $e) {
            report($e);
            throw new FetchException(str_contains($e->getMessage(), 'too large') ? 'The response is too large.' : 'Could not connect to the site.');
        }
    }

    private function absolute(string $from, string $to): string
    {
        if ($to === '') {
            throw new FetchException('The site sent a redirect with no address.');
        }
        if (parse_url($to, PHP_URL_SCHEME)) {
            return $to;
        }
        if (str_starts_with($to, '//')) {
            return 'https:' . $to;
        }
        $base = 'https://' . parse_url($from, PHP_URL_HOST);
        $path = parse_url($from, PHP_URL_PATH) ?: '/';

        return $base . (str_starts_with($to, '/') ? $to : substr($path, 0, strrpos($path, '/') + 1) . $to);
    }

    /** RFC 9309: a missing file allows everything; a server failure allows nothing for now. */
    private function robotsAllow(string $url, array $allowedHosts): bool
    {
        $host = strtolower(parse_url($url, PHP_URL_HOST));
        $rules = Cache::get("gov-robots:$host");
        if ($rules === null) {
            try {
                $rules = $this->get("https://$host/robots.txt", $allowedHosts, [], false)['body'];
            } catch (FetchException $e) {
                if ($e->status === null || $e->status >= 500) {
                    return false;
                }
                $rules = '';
            }
            Cache::put("gov-robots:$host", mb_scrub(substr($rules, 0, 100_000)), now()->addDay());
        }
        $path = (parse_url($url, PHP_URL_PATH) ?: '/') . (($q = parse_url($url, PHP_URL_QUERY)) !== null ? "?$q" : '');

        return self::robotsPermit($rules, $path);
    }

    /** The longest matching rule wins; our own group is used instead of "*" when the site has one. */
    public static function robotsPermit(string $rules, string $path): bool
    {
        $groups = [];
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\r\n|\r|\n/', $rules) as $line) {
            if (!preg_match('/^\s*(user-agent|allow|disallow)\s*:\s*([^#]*)/i', $line, $m)) {
                continue;
            }
            $field = strtolower($m[1]);
            $value = trim($m[2]);
            if ($field === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($value);
                continue;
            }
            $inRules = true;
            foreach ($agents as $agent) {
                $groups[$agent][] = [$field === 'allow', $value];
            }
        }

        $best = -1;
        $allowed = true;
        foreach ($groups[strtolower(self::AGENT)] ?? $groups['*'] ?? [] as [$allow, $pattern]) {
            $regex = '#^' . str_replace(['\*', '\$'], ['.*', '$'], preg_quote($pattern, '#')) . '#';
            if ($pattern !== '' && preg_match($regex, $path) && (strlen($pattern) > $best || (strlen($pattern) === $best && $allow))) {
                $best = strlen($pattern);
                $allowed = $allow;
            }
        }

        return $allowed;
    }
}
