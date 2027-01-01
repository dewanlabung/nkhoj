<?php

namespace App\Domains\Visa\Services;

use App\Domains\Notification\Models\Notification;
use App\Domains\Visa\Models\VisaProfile;

/** Tells a member when their visa or labour contract is running out. */
class VisaReminders
{
    private const DAYS = [180, 90, 30, 7];

    public function __construct(private VisaProgress $progress) {}

    public function send(): int
    {
        $sent = 0;
        $soon = VisaProgress::today()->addDays(max(self::DAYS))->toDateString();
        $today = VisaProgress::today()->toDateString();

        VisaProfile::where('remind', true)
            ->where(fn ($q) => $q->whereBetween('visa_end', [$today, $soon])->orWhereBetween('contract_end', [$today, $soon]))
            ->chunkById(200, function ($profiles) use (&$sent) {
                foreach ($profiles as $profile) {
                    $done = $profile->reminded ?? [];
                    foreach (['visa' => ['भिसा', $profile->visa_end], 'contract' => ['श्रम करार', $profile->contract_end]] as $key => [$name, $end]) {
                        $left = $this->progress->countdown(null, $end);
                        if (!$left || $end->format('Y-m-d') < VisaProgress::today()->toDateString()) {
                            continue;
                        }
                        // The nearest step reached; steps already passed are not sent late.
                        $step = collect(self::DAYS)->filter(fn ($d) => $left['left'] <= $d)->min();
                        if ($step === null || in_array("{$key}:{$step}", $done, true)) {
                            continue;
                        }
                        Notification::create(['user_id' => $profile->user_id, 'type' => 'visa', 'data' => [
                            'message' => "तपाईंको {$name} सकिन {$left['left']} दिन बाँकी छ ({$left['end']})", 'url' => '/visa',
                        ]]);
                        $done[] = "{$key}:{$step}";
                        $sent++;
                    }
                    $profile->forceFill(['reminded' => $done])->save();
                }
            });

        return $sent;
    }
}
