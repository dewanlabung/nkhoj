<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * IPv4-to-country lookup against the bundled ip_country_ranges table (see
 * the create_ip_country_ranges_table migration for where the data comes
 * from). IPv6 addresses always return null — not covered by this dataset.
 */
class GeoIp
{
    public static function countryFor(?string $ip): ?string
    {
        if (!$ip) {
            return null;
        }

        $long = ip2long($ip);
        if ($long === false) {
            return null; // IPv6, or not a real IP
        }
        $long = $long & 0xFFFFFFFF;

        $row = DB::table('ip_country_ranges')
            ->where('start_ip', '<=', $long)
            ->where('end_ip', '>=', $long)
            ->orderByDesc('start_ip')
            ->first();

        return $row?->country_code;
    }
}
