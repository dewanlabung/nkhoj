<?php

namespace App\Support;

use App\Services\SiteSettingsService;

/**
 * The cookie consent banner from Admin > Settings > Localization > Cookies Warning.
 *
 * While it is switched on, Google Analytics and the AdSense script load only after a
 * visitor presses "Accept all", which the browser remembers in the nkhoj_consent
 * cookie. The choice is made in the browser so cached guest pages stay correct.
 * Switched off, the site loads them for everyone, as before.
 */
class CookieConsent
{
    public const COOKIE = 'nkhoj_consent';

    /** Default wording, Nepali first, used wherever the admin left a field empty. */
    public const DEFAULTS = [
        'ne' => [
            'title'       => 'कुकी सूचना',
            'description' => 'nkhoj चलाउन चाहिने आवश्यक कुकीहरू सधैं प्रयोग हुन्छन्। तपाईंले अनुमति दिनुभयो भने मात्र, साइट सुधार्न Google Analytics र विज्ञापनका कुकीहरू पनि प्रयोग गर्छौं।',
            'accept'      => 'सबै स्वीकार्नुहोस्',
            'necessary'   => 'आवश्यक मात्र',
            'policy'      => 'गोपनीयता नीति',
        ],
        'en' => [
            'title'       => 'Cookie notice',
            'description' => 'nkhoj always uses the cookies the site needs to work. Only with your OK do we also use Google Analytics and ad cookies to improve the site.',
            'accept'      => 'Accept all',
            'necessary'   => 'Necessary only',
            'policy'      => 'Privacy policy',
        ],
    ];

    public static function defaults(string $locale): array
    {
        return self::DEFAULTS[$locale] ?? self::DEFAULTS['en'];
    }

    /**
     * The banner's wording for this locale when the banner is on, otherwise null.
     * Switching it on for English turns it on for every language.
     */
    public static function forLocale(string $locale, ?array $settings = null): ?array
    {
        $localized = ($settings ?? app(SiteSettingsService::class)->get())['localized'] ?? [];
        $here = $localized[$locale] ?? [];
        $en   = $localized['en'] ?? [];

        if (empty($here['cookies_enabled']) && empty($en['cookies_enabled'])) {
            return null;
        }

        $d = self::defaults($locale);
        $url = trim((string) ($here['cookies_policy_url'] ?? $en['cookies_policy_url'] ?? ''));
        if (!preg_match('#^(/(?!/)|https?://)#i', $url)) {
            $url = '';
        }

        return [
            'title'       => filled($here['cookies_title'] ?? null) ? $here['cookies_title'] : $d['title'],
            'description' => filled($here['cookies_description'] ?? null) ? $here['cookies_description'] : $d['description'],
            'policy'      => filled($here['cookies_policy_label'] ?? null) ? $here['cookies_policy_label'] : $d['policy'],
            'policy_url'  => $url,
            'accept'      => $d['accept'],
            'necessary'   => $d['necessary'],
        ];
    }
}
