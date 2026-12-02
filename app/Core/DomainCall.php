<?php

namespace App\Core;

use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Safe cross-domain calls for modular monolith on shared hosting.
 * Prevents one domain (QnA, Support, etc.) from crashing others.
 */
class DomainCall
{
    /**
     * Execute a callable safely. On failure, log and return fallback.
     *
     * @template T
     * @param callable(): T $callback
     * @param T|null $fallback
     * @param string|null $domain Label for logs (e.g. 'QnA', 'Blog')
     * @return T|null
     */
    public static function safe(callable $callback, mixed $fallback = null, ?string $domain = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            $label = $domain ? "[$domain] " : '';
            Log::warning("{$label}Domain call failed: " . $e->getMessage(), [
                'exception' => $e,
                'trace'     => $e->getTraceAsString(),
            ]);

            return $fallback;
        }
    }

    /**
     * Same as safe() but rethrows after logging if $rethrow is true.
     */
    public static function safeOrFail(callable $callback, bool $rethrow = false, ?string $domain = null): mixed
    {
        try {
            return $callback();
        } catch (Throwable $e) {
            $label = $domain ? "[$domain] " : '';
            Log::error("{$label}Domain call failed: " . $e->getMessage(), [
                'exception' => $e,
            ]);

            if ($rethrow) {
                throw $e;
            }

            return null;
        }
    }
}
