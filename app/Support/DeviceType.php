<?php

namespace App\Support;

/** A rough desktop/mobile/tablet/bot split from the User-Agent string — good enough for analytics breakdowns, not for serving different markup. */
class DeviceType
{
    public static function fromUserAgent(?string $userAgent): string
    {
        $ua = (string) $userAgent;

        if ($ua === '') {
            return 'unknown';
        }
        if (preg_match('/bot|crawl|spider|slurp|bingpreview/i', $ua)) {
            return 'bot';
        }
        if (preg_match('/ipad|tablet(?!.*mobile)|kindle|playbook|silk/i', $ua)) {
            return 'tablet';
        }
        if (preg_match('/mobi|iphone|ipod|android.*mobile|phone/i', $ua)) {
            return 'mobile';
        }

        return 'desktop';
    }
}
