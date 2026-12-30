<?php

namespace App\Domains\GovInfo\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Public https addresses only. This checks how the address is written; the
 * collector must also check what the name resolves to before it connects.
 */
class SafeSourceUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!self::allows((string) $value)) {
            $fail('Enter a public https:// address, such as https://www.example.go.kr/rss.');
        }
    }

    public static function allows(string $url): bool
    {
        if (preg_match('/[\s\\\\\x00-\x1F\x7F]/', $url)) {
            return false;
        }
        $parts = parse_url($url);
        if (!$parts || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }
        $host = strtolower(rtrim($parts['host'] ?? '', '.'));

        // A real domain name ends in letters, which also rules out every form of IP address.
        return (bool) preg_match('/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+([a-z]{2,}|xn--[a-z0-9-]+)$/', $host)
            && !preg_match('/\.(local|localhost|internal|lan|home|arpa)$/', $host);
    }
}
