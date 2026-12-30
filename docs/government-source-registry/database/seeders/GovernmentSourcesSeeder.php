<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class GovernmentSourcesSeeder extends Seeder
{
    public function run(): void
    {
        $path = base_path('sources.json');

        if (! is_file($path)) {
            $path = base_path('database/seeders/sources.json');
        }

        if (! is_file($path)) {
            throw new \RuntimeException('sources.json was not found. Place it in the project root.');
        }

        $sources = json_decode(file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach ($sources as $source) {
            DB::table('information_sources')->updateOrInsert(
                ['key' => $source['key']],
                [
                    'name_ko' => $source['name_ko'],
                    'name_en' => $source['name_en'] ?? null,
                    'category' => $source['category'],
                    'source_url' => $source['source_url'],
                    'endpoint_url' => $source['endpoint_url'] ?? null,
                    'adapter' => $source['adapter'],
                    'verification_status' => $source['verification_status'],
                    'enabled' => (bool) ($source['enabled'] ?? false),
                    'poll_minutes' => (int) ($source['poll_minutes'] ?? 360),
                    'priority' => (int) ($source['priority'] ?? 3),
                    'keywords' => json_encode($source['keywords'] ?? [], JSON_UNESCAPED_UNICODE),
                    'notes' => $source['notes'] ?? null,
                    'updated_at' => now(),
                    'created_at' => now(),
                ]
            );
        }
    }
}
