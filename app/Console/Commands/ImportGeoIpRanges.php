<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * (Re)loads database/data/ip_country_ranges.csv.gz into ip_country_ranges.
 * The create_ip_country_ranges_table migration already does this once on a
 * fresh database; run this command instead when the data file is refreshed
 * later (e.g. a newer export from ipverse/country-ip-blocks).
 */
class ImportGeoIpRanges extends Command
{
    protected $signature = 'geoip:import';
    protected $description = 'Reload the IPv4-to-country ranges table from database/data/ip_country_ranges.csv.gz';

    public function handle(): int
    {
        $path = database_path('data/ip_country_ranges.csv.gz');
        if (!file_exists($path)) {
            $this->error("Data file not found: {$path}");
            return self::FAILURE;
        }

        DB::table('ip_country_ranges')->truncate();

        $handle = gzopen($path, 'rb');
        $batch = [];
        $total = 0;
        while (($line = gzgets($handle)) !== false) {
            [$cc, $start, $end] = explode(',', trim($line));
            $batch[] = ['country_code' => $cc, 'start_ip' => (int) $start, 'end_ip' => (int) $end];
            if (count($batch) >= 1000) {
                DB::table('ip_country_ranges')->insert($batch);
                $total += count($batch);
                $batch = [];
            }
        }
        if ($batch) {
            DB::table('ip_country_ranges')->insert($batch);
            $total += count($batch);
        }
        gzclose($handle);

        $this->info("Imported {$total} IP ranges.");
        return self::SUCCESS;
    }
}
