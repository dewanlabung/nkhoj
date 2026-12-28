<?php

namespace App\Services;

use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Geometry\Factories\RectangleFactory;
use Intervention\Image\ImageManager;
use Intervention\Image\Typography\FontFactory;

/**
 * Generates a deterministic 1200x630 OG/thumbnail image (gradient background,
 * topic badge, wrapped title, site wordmark) for content that has no thumbnail
 * of its own -- no AI/API involved, just Intervention Image + a bundled font,
 * so it works offline and costs nothing per image.
 */
class ThumbnailGenerator
{
    private const WIDTH = 1200;
    private const HEIGHT = 630;

    /** Curated accent palette used when a Topic has no color of its own. */
    private const PALETTE = [
        '#4f46e5', '#0ea5e9', '#059669', '#d97706',
        '#dc2626', '#7c3aed', '#db2777', '#0d9488',
        '#ea580c', '#4338ca',
    ];

    public function generate(string $title, ?string $topicName = null, ?string $accentColor = null, string $subdir = 'thumbnails'): string
    {
        $manager = new ImageManager(new Driver());
        $image = $manager->createImage(self::WIDTH, self::HEIGHT);

        $base = $this->resolveColor($accentColor, $title);
        $this->paintGradient($image, $base);

        $boldFont = resource_path('fonts/DejaVuSans-Bold.ttf');
        $regularFont = resource_path('fonts/DejaVuSans.ttf');

        if ($topicName && $this->canDraw($topicName)) {
            $image->text(mb_strtoupper($topicName), 72, 84, function (FontFactory $font) use ($boldFont) {
                $font->filename($boldFont);
                $font->size(24);
                $font->color('rgba(255, 255, 255, 0.82)');
                $font->align('left', 'top');
            });
        }

        $titleSize = mb_strlen($title) > 70 ? 42 : (mb_strlen($title) > 40 ? 50 : 58);

        if ($this->canDraw($title)) $image->text($title, 72, 170, function (FontFactory $font) use ($boldFont, $titleSize) {
            $font->filename($boldFont);
            $font->size($titleSize);
            $font->color('#ffffff');
            $font->align('left', 'top');
            $font->lineHeight(1.25);
            $font->wrap(self::WIDTH - 144);
        });

        $image->text('NKHOJ', self::WIDTH - 72, self::HEIGHT - 54, function (FontFactory $font) use ($regularFont) {
            $font->filename($regularFont);
            $font->size(24);
            $font->color('rgba(255, 255, 255, 0.55)');
            $font->align('right', 'top');
        });

        $filename = 'auto_' . time() . '_' . Str::random(8) . '.jpg';
        $dir = 'uploads/' . trim($subdir, '/');
        if (!is_dir(public_path($dir))) {
            mkdir(public_path($dir), 0755, true);
        }
        $destPath = public_path($dir . '/' . $filename);
        $image->save($destPath, quality: 85);

        return '/' . $dir . '/' . $filename;
    }

    /**
     * The bundled font has no Nepali or Korean letters, and the image library
     * cannot arrange Nepali vowel signs. Better no words than empty boxes.
     */
    public function canDraw(string $text): bool
    {
        return (bool) preg_match('/^[\p{Latin}\p{Greek}\p{Cyrillic}\p{Common}]*$/u', $text);
    }

    private function paintGradient($image, string $hex): void
    {
        [$r, $g, $b] = $this->hexToRgb($hex);
        $r2 = (int) ($r * 0.42);
        $g2 = (int) ($g * 0.42);
        $b2 = (int) ($b * 0.42);

        $step = 6;
        for ($y = 0; $y < self::HEIGHT; $y += $step) {
            $t = $y / self::HEIGHT;
            $cr = (int) ($r + ($r2 - $r) * $t);
            $cg = (int) ($g + ($g2 - $g) * $t);
            $cb = (int) ($b + ($b2 - $b) * $t);
            $color = sprintf('#%02x%02x%02x', $cr, $cg, $cb);

            $image->drawRectangle(function (RectangleFactory $rect) use ($y, $step, $color) {
                $rect->at(0, $y);
                $rect->size(self::WIDTH, $step + 1);
                $rect->background($color);
            });
        }
    }

    private function resolveColor(?string $accentColor, string $seed): string
    {
        if ($accentColor && preg_match('/^#?[0-9a-fA-F]{6}$/', $accentColor)) {
            return '#' . ltrim($accentColor, '#');
        }

        $index = crc32($seed) % count(self::PALETTE);

        return self::PALETTE[$index];
    }

    private function hexToRgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [
            hexdec(substr($hex, 0, 2)),
            hexdec(substr($hex, 2, 2)),
            hexdec(substr($hex, 4, 2)),
        ];
    }
}
