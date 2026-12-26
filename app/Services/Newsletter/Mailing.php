<?php

namespace App\Services\Newsletter;

use App\Models\Core\NewsletterSubscriber;
use App\Models\EmailCampaign;
use App\Models\UserEngagement\User;
use App\Services\SiteSettingsService;
use App\Support\SafeHtml;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * Queues a newsletter and sends it a batch at a time, so it works on shared
 * hosting with no queue worker and stays under the host's sending limit.
 */
class Mailing
{
    public const ROLES = ['admin' => 'Administrators', 'editor' => 'Moderators / Editors', 'author' => 'Authors', 'reader' => 'Members'];
    private const IDLE_DAYS = ['week' => 7, 'month' => 30, '3months' => 91, '6months' => 182, '9months' => 274, 'year' => 365];

    public function __construct(private SiteSettingsService $settings) {}

    public function audiences(): array
    {
        return [
            'all'        => 'All members',
            'activated'  => 'Members who verified their email',
            'inactive'   => 'Members who have not verified their email',
            'week'       => 'Members not seen for 1 week',
            'month'      => 'Members not seen for 1 month',
            '3months'    => 'Members not seen for 3 months',
            '6months'    => 'Members not seen for 6 months',
            '9months'    => 'Members not seen for 9 months',
            'year'       => 'Members not seen for 1 year',
            'pro'        => 'Only Pro members',
            'not_pro'    => 'Only non-Pro members',
            'groups'     => 'Specific user groups',
            'newsletter' => 'Newsletter subscribers',
        ];
    }

    public function perMinute(): int
    {
        return max(1, min(100, (int) ($this->settings->get()['newsletter_per_minute'] ?? 20)));
    }

    public function setPerMinute(int $value): void
    {
        $this->settings->merge(['newsletter_per_minute' => max(1, min(100, $value))]);
    }

    /** False while mail only goes to the log file. */
    public function mailReady(): bool
    {
        return config('mail.default') !== 'log';
    }

    /** Members who may be emailed: opted in, not banned, not leaving. */
    private function members(string $filter, array $roles = []): Builder
    {
        $q = User::query()->where('newsletter_enabled', true)->where('is_banned', false)->whereNotNull('email')->where('email', '!=', '');
        if (Schema::hasColumn('users', 'deletion_requested_at')) {
            $q->whereNull('deletion_requested_at');
        }

        if (isset(self::IDLE_DAYS[$filter])) {
            $since = now()->subDays(self::IDLE_DAYS[$filter]);
            // Never seen counts from the day they joined.
            $q->whereRaw('COALESCE(last_seen_at, created_at) < ?', [$since]);
        }

        $paid = fn ($sub) => $sub->from('subscriptions')->whereColumn('subscriptions.user_id', 'users.id')
            ->where('status', 'active')->where(fn ($w) => $w->whereNull('ends_at')->orWhere('ends_at', '>', now()));

        return match ($filter) {
            'activated' => $q->whereNotNull('email_verified_at'),
            'inactive'  => $q->whereNull('email_verified_at'),
            'pro'       => $q->whereExists($paid),
            'not_pro'   => $q->whereNotExists($paid),
            'groups'    => $q->whereIn('role', array_intersect($roles, array_keys(self::ROLES))),
            default     => $q,
        };
    }

    public function count(string $filter, array $roles = []): int
    {
        return $filter === 'newsletter'
            ? NewsletterSubscriber::where('is_active', true)->count()
            : $this->members($filter, $roles)->count();
    }

    /** Writes one delivery row per address and starts the campaign. Returns how many. */
    public function queue(EmailCampaign $campaign, array $roles = []): int
    {
        $filter = $campaign->recipient_filter;
        $insert = fn (array $rows) => DB::table('newsletter_deliveries')->insertOrIgnore($rows);

        if ($filter === 'newsletter') {
            NewsletterSubscriber::where('is_active', true)->chunkById(500, fn ($subs) => $insert($subs->map(fn ($s) => [
                'campaign_id' => $campaign->id, 'email' => $s->email, 'user_id' => null, 'token' => $s->token,
            ])->all()));
        } else {
            $this->members($filter, $roles)->select('id', 'email')->chunkById(500, fn ($users) => $insert($users->map(fn ($u) => [
                'campaign_id' => $campaign->id, 'email' => $u->email, 'user_id' => $u->id, 'token' => null,
            ])->all()));
        }

        $total = DB::table('newsletter_deliveries')->where('campaign_id', $campaign->id)->count();
        $campaign->forceFill(['total_recipients' => $total, 'status' => $total ? 'sending' : 'completed', 'sent_at' => now()])->save();

        return $total;
    }

    /**
     * Sends the next batch. At most one batch a minute, whether it is the cron
     * job or an open admin page that asks. Returns how many were handled.
     */
    public function sendBatch(): int
    {
        if (!$this->mailReady() || !Cache::add('newsletter:batch', 1, 55)) {
            return 0;
        }

        // A row left at "sending" may already have gone out, so it is not retried.
        DB::table('newsletter_deliveries')->where('status', 'sending')->where('claimed_at', '<', now()->subMinutes(10))
            ->update(['status' => 'failed', 'error' => 'Sending was interrupted']);

        $rows = DB::table('newsletter_deliveries')
            ->join('email_campaigns', 'email_campaigns.id', '=', 'newsletter_deliveries.campaign_id')
            ->where('email_campaigns.status', 'sending')->where('newsletter_deliveries.status', 'pending')
            ->orderBy('newsletter_deliveries.id')->limit($this->perMinute())
            ->get(['newsletter_deliveries.*']);

        $campaigns = EmailCampaign::whereIn('id', $rows->pluck('campaign_id')->unique())->get()->keyBy('id');
        $handled = 0;

        foreach ($rows as $row) {
            $claimed = DB::table('newsletter_deliveries')->where('id', $row->id)->where('status', 'pending')
                ->update(['status' => 'sending', 'claimed_at' => now()]);
            if (!$claimed) {
                continue;
            }
            try {
                $campaign = $campaigns[$row->campaign_id];
                $this->deliver($row->email, $campaign->subject, $campaign->html_content, $this->unsubscribeUrl($row->user_id, $row->token));
                DB::table('newsletter_deliveries')->where('id', $row->id)->update(['status' => 'sent', 'sent_at' => now()]);
            } catch (\Throwable $e) {
                report($e);
                DB::table('newsletter_deliveries')->where('id', $row->id)->update(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250, '')]);
            }
            $handled++;
        }

        EmailCampaign::where('status', 'sending')->get()->each(fn ($c) => $this->refresh($c));

        return $handled;
    }

    private function refresh(EmailCampaign $campaign): void
    {
        $counts = DB::table('newsletter_deliveries')->where('campaign_id', $campaign->id)
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        if ($counts->isEmpty()) {
            return;   // sent by the old screen; nothing queued to track
        }

        $sent = (int) ($counts['sent'] ?? 0);
        $failed = (int) ($counts['failed'] ?? 0);
        $data = ['sent_count' => $sent, 'failed_count' => $failed];
        if (!($counts['pending'] ?? 0) && !($counts['sending'] ?? 0)) {
            $data += ['status' => $sent ? 'completed' : 'failed', 'completed_at' => now()];
        }
        $campaign->forceFill($data)->save();
    }

    /** Replaces {site_name}, {site_url} and {date}. */
    public function fill(string $text): string
    {
        return strtr($text, [
            '{site_name}' => (string) ($this->settings->get()['site_name'] ?? config('app.name')),
            '{site_url}'  => rtrim(config('app.url'), '/'),
            '{date}'      => now()->format('j F Y'),
        ]);
    }

    private function data(string $html, ?string $unsubscribe): array
    {
        // Pictures picked in the editor are root-relative; mail needs full addresses.
        $body = preg_replace('#(src|href)=(["\'])/(?!/)#i', '$1=$2' . rtrim(config('app.url'), '/') . '/', $this->fill($html));

        return ['body' => $body, 'unsubscribe' => $unsubscribe, 'site' => config('mail.from.name') ?: config('app.name')];
    }

    /** The full email as the reader gets it, for previews. */
    public function render(string $html): string
    {
        return view('emails.newsletter', $this->data($html, null))->render();
    }

    /** One message, with the unsubscribe link and headers when there is one. */
    public function deliver(string $email, string $subject, string $html, ?string $unsubscribe = null): void
    {
        $data = $this->data($html, $unsubscribe);
        $subject = $this->fill($subject);

        Mail::send('emails.newsletter', $data, function ($message) use ($email, $subject, $unsubscribe) {
            $message->to($email)->subject($subject);
            if ($unsubscribe) {
                $headers = $message->getSymfonyMessage()->getHeaders();
                $headers->addTextHeader('List-Unsubscribe', '<' . $unsubscribe . '>');
                $headers->addTextHeader('List-Unsubscribe-Post', 'List-Unsubscribe=One-Click');
            }
        });
    }

    public function unsubscribeUrl(?int $userId, ?string $token): ?string
    {
        if ($userId) {
            return URL::signedRoute('newsletter.leave', ['user' => $userId]);
        }

        return $token ? url('/newsletter/unsubscribe/' . $token) : null;
    }

    public function text(string $html): string
    {
        return SafeHtml::text($html);
    }
}
