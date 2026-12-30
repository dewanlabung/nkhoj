<?php

namespace App\Domains\GovInfo\Services;

use App\Domains\GovInfo\Models\InformationSource;

/**
 * Loads the starter list. It only adds sources that are not there yet, so it
 * never undoes an admin's edits, and everything arrives switched off.
 */
class SourceImporter
{
    private const ADAPTERS = [
        'rss' => 'rss', 'atom' => 'atom', 'api' => 'api', 'api_candidate' => 'api', 'api_catalog' => 'api',
        'crawler_candidate' => 'crawler', 'manual_monitor' => 'manual',
    ];

    public function importMissing(?string $path = null): int
    {
        $rows = json_decode(file_get_contents($path ?? resource_path('data/gov_sources.json')), true, 512, JSON_THROW_ON_ERROR);
        $have = InformationSource::withTrashed()->pluck('key')->flip();
        $added = 0;

        foreach ($rows as $row) {
            if ($have->has($row['key'])) {
                continue;
            }
            InformationSource::create([
                'key'                 => $row['key'],
                'name_ko'             => $row['name_ko'],
                'name_en'             => $row['name_en'] ?? null,
                'category'            => $row['category'],
                'source_url'          => $row['source_url'],
                'endpoint_url'        => $row['endpoint_url'] ?? null,
                'adapter'             => self::ADAPTERS[$row['adapter']] ?? 'manual',
                'publishing_mode'     => 'manual',
                // The list's own claim is not proof: a source is verified only by a test from this server.
                'verification_status' => 'unverified',
                'enabled'             => false,
                'poll_minutes'        => (int) ($row['poll_minutes'] ?? 360),
                'priority'            => (int) ($row['priority'] ?? 3),
                'keywords'            => $row['keywords'] ?? [],
                'notes'               => $row['notes'] ?? null,
            ]);
            $added++;
        }

        return $added;
    }
}
