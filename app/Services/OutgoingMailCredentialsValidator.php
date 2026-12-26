<?php

namespace App\Services;

use App\Mail\MailTestMailable;
use App\Services\Mail\MailConfig;
use Illuminate\Support\Facades\Mail;
use Throwable;

class OutgoingMailCredentialsValidator
{
    /**
     * Temporarily apply SMTP credentials from the given settings array,
     * send a test email to $recipient, and return an error string on failure
     * or null on success.
     */
    public function validate(array $settings, string $recipient): ?string
    {
        $this->applyConfig($settings);

        try {
            Mail::to($recipient)->send(new MailTestMailable());
            return null;
        } catch (Throwable $e) {
            return $this->friendlyError($e);
        }
    }

    private function applyConfig(array $settings): void
    {
        MailConfig::apply($settings);

        // Drop any mailer already built with the old values.
        foreach (['smtp', 'sendmail', 'gmail-api'] as $name) {
            app('mail.manager')->purge($name);
        }
    }

    private function friendlyError(Throwable $e): string
    {
        $msg = $e->getMessage();

        if (str_contains($msg, 'Connection refused') || str_contains($msg, 'connection timed out')) {
            return 'Could not connect to the mail server. Check the host and port.';
        }
        if (str_contains($msg, 'Authentication')) {
            return 'Authentication failed. Check your username and password.';
        }
        if (str_contains($msg, 'SSL') || str_contains($msg, 'TLS')) {
            return 'Encryption error. Try changing the encryption setting.';
        }

        return 'Mail test failed: ' . $msg;
    }
}
