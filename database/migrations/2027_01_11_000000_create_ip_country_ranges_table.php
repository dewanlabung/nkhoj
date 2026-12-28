<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * IPv4-to-country lookup, for search analytics (no account/API key needed).
 * Data: ipverse/country-ip-blocks (RIR-delegated, CC0), aggregated into plain
 * start/end IPv4 ranges at database/data/ip_country_ranges.csv.gz. IPv6 isn't
 * covered — GeoIp::countryFor() returns null for it, which is fine for a
 * "mostly IPv4 visitors" analytics feature, not a hard requirement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ip_country_ranges', function (Blueprint $table) {
            $table->id();
            $table->char('country_code', 2);
            $table->unsignedInteger('start_ip');
            $table->unsignedInteger('end_ip');
            $table->index(['start_ip', 'end_ip']);
        });

        $path = database_path('data/ip_country_ranges.csv.gz');
        if (!file_exists($path)) {
            return; // seed later with `php artisan geoip:import` if the data file is missing
        }

        $handle = gzopen($path, 'rb');
        $batch = [];
        while (($line = gzgets($handle)) !== false) {
            [$cc, $start, $end] = explode(',', trim($line));
            $batch[] = ['country_code' => $cc, 'start_ip' => (int) $start, 'end_ip' => (int) $end];
            if (count($batch) >= 1000) {
                DB::table('ip_country_ranges')->insert($batch);
                $batch = [];
            }
        }
        if ($batch) {
            DB::table('ip_country_ranges')->insert($batch);
        }
        gzclose($handle);
    }

    public function down(): void
    {
        Schema::dropIfExists('ip_country_ranges');
    }
};
