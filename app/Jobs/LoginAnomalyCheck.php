<?php

namespace App\Jobs;

use App\Models\LoggingAnalytics\LoginHistory;
use App\Models\UserEngagement\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;

class LoginAnomalyCheck implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(
        public readonly int $userId,
        public readonly string $ip,
        public readonly string $userAgent,
    ) {}

    public function handle(): void
    {
        $user = User::find($this->userId);
        if (!$user || !$user->email) return;

        // Compare against last 10 known IPs
        $knownIps = LoginHistory::where('user_id', $this->userId)
            ->where('successful', true)
            ->where('created_at', '<', now()->subMinutes(5)) // exclude just-recorded login
            ->orderByDesc('created_at')
            ->limit(10)
            ->pluck('ip_address')
            ->filter()
            ->unique()
            ->values();

        // If we have history and current IP is completely new, send alert
        if ($knownIps->count() >= 2 && !$knownIps->contains($this->ip)) {
            $data = [
                'user'   => $user,
                'ip'     => $this->ip,
                'device' => self::device($this->userAgent),
                'time'   => now()->timezone(config('app.timezone'))->format('j M Y, g:i a T'),
            ];
            Mail::send('emails.new-login', $data, function ($m) use ($user) {
                $m->to($user->email)->subject('New sign-in to your ' . config('app.name') . ' account');
            });
        }
    }

    /** "Chrome on Windows" reads better than a raw user agent string. */
    public static function device(string $agent): string
    {
        $find = function (array $names) use ($agent) {
            foreach ($names as $needle => $name) {
                if (stripos($agent, $needle) !== false) {
                    return $name;
                }
            }
        };
        $browser = $find(['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $system = $find(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'Linux' => 'Linux']);

        return implode(' on ', array_filter([$browser, $system])) ?: ($agent !== '' ? mb_substr($agent, 0, 80) : 'Unknown');
    }
}
