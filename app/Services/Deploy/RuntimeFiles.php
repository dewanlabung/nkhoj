<?php

namespace App\Services\Deploy;

/**
 * Keeps files that the live site writes itself (the admin's saved settings)
 * unchanged while a deploy resets the code to what is in git.
 */
class RuntimeFiles
{
    public const PATHS = ['storage/app/site_settings.json'];

    /** Runs $reset and puts every runtime file back afterwards, whatever happened. */
    public static function preserve(string $base, callable $reset): mixed
    {
        $saved = [];
        foreach (self::PATHS as $path) {
            $file = "$base/$path";
            if (!is_file($file)) {
                continue;
            }
            $saved[$file] = file_get_contents($file);
            // A second copy on disk, in case the deploy is killed half way. Ignored by git.
            @file_put_contents("$file.before-deploy", $saved[$file]);
            // A skip-worktree mark makes git refuse to remove the file from the repository later.
            exec('cd ' . escapeshellarg($base) . ' && git update-index --no-skip-worktree ' . escapeshellarg($path) . ' 2>/dev/null');
        }

        try {
            return $reset();
        } finally {
            foreach ($saved as $file => $content) {
                if (!is_dir(dirname($file))) {
                    mkdir(dirname($file), 0755, true);
                }
                file_put_contents($file, $content);
            }
        }
    }
}
