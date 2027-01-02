<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/** Admin > Content > File upload, applied. Unsaved values keep how uploads behaved before. */
class UploadRules
{
    /** Never stored, whatever the admin lists: the server or a browser would run these. */
    private const NEVER = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'pht', 'phps', 'phar', 'cgi', 'pl', 'py', 'sh',
        'asp', 'aspx', 'jsp', 'htaccess', 'htm', 'html', 'xhtml', 'shtml', 'svg', 'svgz', 'xml', 'js', 'mjs', 'exe'];

    /** A saved size in kilobytes, or the given default. */
    public static function maxKb(string $key, int $defaultMb, int $capMb = 500): int
    {
        return SiteOption::limit($key, $defaultMb, $capMb) * 1024;
    }

    public static function imageFormat(): string
    {
        return (string) SiteOption::get('image_format', 'webp');
    }

    /** The saved image size limit, for every picture that is processed. */
    public static function checkImage(UploadedFile $file): void
    {
        if (SiteOption::get('max_image_size') && $file->getSize() > self::maxKb('max_image_size', 8, 20) * 1024) {
            self::refuse('This picture is larger than the allowed size.');
        }
    }

    /** For the admin media library, which keeps files exactly as they were sent. */
    public static function checkLibraryFile(UploadedFile $file): void
    {
        $name = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension());

        if (!preg_match('/^[a-z0-9]{1,8}$/', $ext) || in_array($ext, self::NEVER, true)) {
            self::refuse("{$name}: this type of file cannot be uploaded.");
        }

        $allowed = array_filter(array_map(
            fn ($e) => strtolower(ltrim(trim($e), '.')),
            explode(',', (string) SiteOption::get('allowed_extensions', ''))
        ));
        if ($allowed && !in_array($ext, $allowed, true)) {
            self::refuse("{$name}: only these file types are allowed: " . implode(', ', $allowed) . '.');
        }

        $type = strtok((string) $file->getMimeType(), '/');
        $key = ['image' => 'max_image_size', 'video' => 'max_video_size', 'audio' => 'max_audio_size'][$type] ?? 'max_file_size';
        $limitKb = SiteOption::get($key) ? self::maxKb($key, 50) : 51200;
        if ($file->getSize() > $limitKb * 1024) {
            self::refuse("{$name}: this file is larger than the allowed size.");
        }
    }

    private static function refuse(string $message): never
    {
        throw ValidationException::withMessages(['files' => $message]);
    }
}
