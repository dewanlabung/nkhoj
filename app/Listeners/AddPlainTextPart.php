<?php

namespace App\Listeners;

use Illuminate\Mail\Events\MessageSending;

/** Gives an HTML-only email a readable text version, with link addresses kept. */
class AddPlainTextPart
{
    public function handle(MessageSending $event): void
    {
        $html = $event->message->getHtmlBody();
        if (!is_string($html) || $event->message->getTextBody()) {
            return;
        }

        $text = preg_replace('#<(head|style|script)\b.*?</\1>#si', '', $html);
        $text = preg_replace('#<a\b[^>]*href="(https?://[^"]+)"[^>]*>(.*?)</a>#si', '$2: $1', $text);
        $text = preg_replace('#</(p|h1|h2|h3|tr|div|li)>|<br\s*/?>#i', "\n", $text);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace(["/[ \t]+/", "/ *\n */", "/\n{3,}/"], [' ', "\n", "\n\n"], $text);

        $event->message->text(trim($text));
    }
}
