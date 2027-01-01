<?php

namespace App\Traits;

use Illuminate\Support\Str;
use Intervention\Image\Format;
use Intervention\Image\ImageManager;
use Intervention\Image\Drivers\Gd\Driver;

trait SavesOptimizedThumbnail
{
    protected function saveOptimizedThumbnail(\Illuminate\Http\UploadedFile $file, string $subdir = ''): string
    {
        $filename = time() . '_' . Str::random(8) . '.webp';
        $dir      = 'uploads' . ($subdir ? '/' . trim($subdir, '/') : '');
        $destPath = public_path($dir . '/' . $filename);

        if (!is_dir(public_path($dir))) {
            mkdir(public_path($dir), 0755, true);
        }

        try {
            $manager = new ImageManager(new Driver());
            $manager->decode($file->getRealPath())
                ->scaleDown(1200, 675)
                ->encodeUsingFormat(Format::WEBP, quality: 80)
                ->save($destPath);
        } catch (\Throwable) {
            // Keep the original only as a picture: the name and ending never come from the visitor.
            $ext = $file->extension();
            abort_unless(in_array($ext, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true), 422, 'That picture could not be read.');
            $filename = time() . '_' . Str::random(8) . '.' . $ext;
            $destPath = public_path($dir . '/' . $filename);
            $file->move(public_path($dir), $filename);
        }

        return '/' . $dir . '/' . $filename;
    }
}
