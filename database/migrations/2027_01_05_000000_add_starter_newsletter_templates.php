<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Starter newsletter designs. Tables and inline styles only, so they look the
 * same in mail apps. {site_name}, {site_url} and {date} are filled in when
 * sent; text in [square brackets] is for the writer to replace.
 */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('newsletter_templates')) {
            return;
        }

        foreach ($this->templates() as [$name, $subject, $html]) {
            if (!DB::table('newsletter_templates')->where('name', $name)->exists()) {
                DB::table('newsletter_templates')->insert([
                    'name' => $name, 'subject' => $subject, 'html_content' => $html,
                    'is_default' => false, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        // Kept: the site owner may have edited them.
    }

    /** A coloured heading block. */
    private function hero(string $background, string $kicker, string $title, string $line, string $text = '#ffffff'): string
    {
        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 24px"><tr>'
            . '<td align="center" style="background-color:' . $background . ';border-radius:12px;padding:32px 20px;color:' . $text . '">'
            . '<p style="margin:0 0 8px;font-size:12px;letter-spacing:2px;text-transform:uppercase;color:' . $text . '">' . $kicker . '</p>'
            . '<h1 style="margin:0;font-size:28px;line-height:1.25;color:' . $text . '">' . $title . '</h1>'
            . '<p style="margin:12px 0 0;font-size:15px;color:' . $text . '">' . $line . '</p>'
            . '</td></tr></table>';
    }

    private function button(string $label, string $color, string $url = '{site_url}'): string
    {
        return '<p style="text-align:center;margin:28px 0 8px"><a href="' . $url . '" style="display:inline-block;background-color:' . $color
            . ';color:#ffffff;text-decoration:none;font-weight:bold;font-size:15px;padding:13px 28px;border-radius:8px">' . $label . '</a></p>';
    }

    /** Rows with a coloured marker on the left. */
    private function rows(array $items, string $color, string $tint): string
    {
        $html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:8px 0">';
        foreach ($items as [$mark, $title, $text]) {
            $html .= '<tr><td width="52" valign="top" style="padding:10px 0"><span style="display:inline-block;width:38px;line-height:38px;text-align:center;border-radius:10px;background-color:'
                . $tint . ';color:' . $color . ';font-weight:bold;font-size:16px">' . $mark . '</span></td>'
                . '<td valign="top" style="padding:10px 0;border-bottom:1px solid #eef0f4"><p style="margin:0;font-weight:bold;font-size:16px;color:#111827">' . $title . '</p>'
                . '<p style="margin:4px 0 0;font-size:14px;color:#6b7280">' . $text . '</p></td></tr>';
        }

        return $html . '</table>';
    }

    private function p(string $text): string
    {
        return '<p style="margin:0 0 14px;font-size:15px;color:#374151">' . $text . '</p>';
    }

    private function templates(): array
    {
        return [
            ['Weekly Digest', 'This week on {site_name}: {date}',
                $this->hero('#4f46e5', '{date}', 'Your week in stories', 'The best of {site_name}, picked for you')
                . $this->p('Namaste! Here is what people were reading and talking about this week.')
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 16px"><tr><td style="border:1px solid #e5e7eb;border-radius:12px;padding:18px">'
                . '<p style="margin:0 0 6px;font-size:11px;letter-spacing:1px;text-transform:uppercase;color:#4f46e5;font-weight:bold">Top story</p>'
                . '<p style="margin:0 0 8px;font-size:20px;font-weight:bold;color:#111827">[Headline of the top story]</p>'
                . $this->p('[Two sentences that make people want to read it.]')
                . '<a href="{site_url}" style="color:#4f46e5;font-weight:bold;text-decoration:none">Read the story &rarr;</a></td></tr></table>'
                . $this->rows([['1', '[Second story]', '[One line about it.]'], ['2', '[Third story]', '[One line about it.]'], ['3', '[A question people are answering]', '[One line about it.]']], '#4f46e5', '#eef2ff')
                . $this->button('See everything new', '#4f46e5')],

            ['Big Announcement', 'Something new on {site_name}',
                $this->hero('#111827', 'Announcement', '[Your big news in a few words]', '[One line on why it matters]')
                . $this->p('Hello,')
                . $this->p('[Say what is new and when it starts. Keep it short and plain.]')
                . $this->rows([['&#10003;', '[First thing people can do]', '[Short detail.]'], ['&#10003;', '[Second thing]', '[Short detail.]'], ['&#10003;', '[Third thing]', '[Short detail.]']], '#047857', '#ecfdf5')
                . $this->button('Try it now', '#111827')
                . $this->p('Thank you for being part of {site_name}.')],

            ['Welcome', 'Welcome to {site_name}',
                $this->hero('#0f766e', 'Welcome', 'We are glad you are here', '{site_name} is a place to read, write and ask')
                . $this->p('Namaste! Here are three easy ways to begin.')
                . $this->rows([['1', 'Follow what you like', 'Pick topics and pages, and your feed fills up.'], ['2', 'Share your first post', 'A story, a recipe, a question or an event.'], ['3', 'Join the conversation', 'Comment and react. People answer back.']], '#0f766e', '#ccfbf1')
                . $this->button('Get started', '#0f766e')],

            ['Event Invitation', 'You are invited: [event name]',
                $this->hero('#7c3aed', 'You are invited', '[Event name]', '[A short line about the event]')
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;margin:0 0 18px;background-color:#f5f3ff"><tr>'
                . '<td align="center" width="33%" style="padding:16px 8px"><p style="margin:0;font-size:11px;text-transform:uppercase;color:#7c3aed;font-weight:bold">Date</p><p style="margin:6px 0 0;font-size:15px;font-weight:bold;color:#111827">[Day, Month]</p></td>'
                . '<td align="center" width="34%" style="padding:16px 8px"><p style="margin:0;font-size:11px;text-transform:uppercase;color:#7c3aed;font-weight:bold">Time</p><p style="margin:6px 0 0;font-size:15px;font-weight:bold;color:#111827">[Start time]</p></td>'
                . '<td align="center" width="33%" style="padding:16px 8px"><p style="margin:0;font-size:11px;text-transform:uppercase;color:#7c3aed;font-weight:bold">Place</p><p style="margin:6px 0 0;font-size:15px;font-weight:bold;color:#111827">[Venue or online]</p></td>'
                . '</tr></table>'
                . $this->p('[What will happen, who it is for, and what to bring.]')
                . $this->button('Save my place', '#7c3aed', '{site_url}/events')],

            ['Festival Greeting', 'शुभकामना! Warm wishes from {site_name}',
                $this->hero('#b91c1c', '&#10047; &#10047; &#10047;', 'हार्दिक मंगलमय शुभकामना', 'Warm wishes to you and your family', '#fef3c7')
                . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse"><tr><td align="center" style="border:2px solid #f59e0b;border-radius:12px;padding:24px 18px">'
                . '<p style="margin:0 0 10px;font-size:18px;font-weight:bold;color:#92400e">[Festival name] को शुभकामना</p>'
                . $this->p('यस पावन अवसरमा तपाईं र तपाईंको परिवारमा सुख, शान्ति र समृद्धिको कामना गर्दछौं।')
                . $this->p('May this festival bring you health, joy and good times with the people you love.')
                . '<p style="margin:0;font-size:14px;color:#92400e">— {site_name} परिवार</p></td></tr></table>'
                . $this->button('Share your festival story', '#b91c1c')],

            ['We Miss You', 'It has been a while',
                $this->hero('#fef3c7', 'A small hello', 'We miss you', 'Here is what you have been missing', '#78350f')
                . $this->p('It has been a while since you visited {site_name}. No pressure, just a few things worth a look.')
                . $this->rows([['&#9733;', '[A popular story]', '[One line about it.]'], ['&#63;', '[A question you could answer]', '[One line about it.]'], ['&#9829;', '[Something new on the site]', '[One line about it.]']], '#b45309', '#fef3c7')
                . $this->button('Come and see', '#d97706')],
        ];
    }
};
