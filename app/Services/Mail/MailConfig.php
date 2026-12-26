<?php

namespace App\Services\Mail;

/**
 * Turns the saved email settings into the running mail config. Used at boot,
 * after saving and by the test button, so all three always agree.
 */
class MailConfig
{
    public static function apply(array $email): void
    {
        $service = $email['service'] ?? 'smtp';

        if ($service === 'gmail-api' && GmailClient::tokenExists()) {
            config([
                'mail.default'           => 'gmail-api',
                'mail.mailers.gmail-api' => ['transport' => 'gmail-api'],
                'mail.from.address'      => GmailClient::connectedEmail() ?: config('mail.from.address'),
            ]);
        } elseif ($service === 'sendmail') {
            config(['mail.default' => 'sendmail']);
        } elseif (!empty($email['host'])) {
            $port = (int) ($email['port'] ?? 587) ?: 587;
            $auth = $email['auth'] ?? true;

            config([
                'mail.default'               => 'smtp',
                'mail.mailers.smtp.host'     => $email['host'],
                'mail.mailers.smtp.port'     => $port,
                // Laravel picks the connection type from the scheme, not from "encryption".
                'mail.mailers.smtp.scheme'   => self::usesSsl($port, $email['encryption'] ?? 'tls') ? 'smtps' : 'smtp',
                'mail.mailers.smtp.username' => $auth ? ($email['username'] ?? null) : null,
                'mail.mailers.smtp.password' => $auth ? ($email['password'] ?? null) : null,
            ]);
        } else {
            return;
        }

        if ($service !== 'gmail-api' && !empty($email['from_address'])) {
            config(['mail.from.address' => $email['from_address']]);
        }
        if (!empty($email['title'])) {
            config(['mail.from.name' => $email['title']]);
        }
        if (!empty($email['reply_to'])) {
            config(['mail.reply_to' => ['address' => $email['reply_to'], 'name' => $email['title'] ?? config('app.name')]]);
        }
    }

    /** The standard ports settle it; any other port follows the switch. */
    public static function usesSsl(int $port, ?string $encryption): bool
    {
        return match ($port) {
            465           => true,
            25, 587, 2525 => false,
            default       => $encryption === 'ssl',
        };
    }
}
