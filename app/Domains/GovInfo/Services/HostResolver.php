<?php

namespace App\Domains\GovInfo\Services;

/** Looks a name up. Separate so tests need no network. */
class HostResolver
{
    /** @return string[] */
    public function addresses(string $host): array
    {
        $found = gethostbynamel($host) ?: [];
        // Some shared hosts switch this function off; IPv4 alone is then enough.
        foreach ((function_exists('dns_get_record') ? @dns_get_record($host, DNS_AAAA) : []) ?: [] as $record) {
            $found[] = $record['ipv6'];
        }

        return $found;
    }
}
