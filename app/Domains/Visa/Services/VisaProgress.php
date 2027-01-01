<?php

namespace App\Domains\Visa\Services;

use App\Domains\Visa\Models\VisaProfile;
use App\Services\SiteSettingsService;
use Illuminate\Support\Carbon;

/** Turns a member's saved dates and answers into what the page draws. */
class VisaProgress
{
    public const TZ = 'Asia/Seoul';

    /** What the goal is measured against. The admin changes these; they are not official rules. */
    public static function targets(): array
    {
        return (app(SiteSettingsService::class)->get()['visa'] ?? []) + [
            'income' => 0,
            'volunteer' => 0,
            'kiip' => 5,
            'routes' => [
                'रोजगार भिसा: E-9 > E-7-4 > F-2-R > F-5',
                'रोजगार भिसा (क्षेत्रीय): E-9 > E-7-4R > F-2-R > F-5',
                'विद्यार्थी भिसा: D-4 > D-2 > F-2-R > F-5',
                'विद्यार्थी भिसा (अर्को बाटो): D-4 > D-2 > E-7-2 > F-2-7 > F-5',
            ],
            'checklist' => ['कर बाँकी नभएको प्रमाण', 'स्वास्थ्य बीमा शुल्क नियमित', 'आपराधिक रेकर्ड प्रमाणपत्र', 'सम्पत्ति वा निक्षेपको कागजात'],
        ];
    }

    /** @return array<int, array{label: string, codes: string[]}> lines like "name: A > B > C" */
    public static function routes(): array
    {
        return collect(self::targets()['routes'])->map(function (string $line) {
            [$label, $path] = array_pad(explode(':', $line, 2), 2, null);
            [$label, $path] = $path === null ? ['', $label] : [trim($label), $path];

            return ['label' => $label, 'codes' => array_values(array_filter(array_map('trim', explode('>', $path))))];
        })->filter(fn ($route) => count($route['codes']) > 1)->values()->all();
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now(self::TZ)->toDateString(), self::TZ);
    }

    private static function date(mixed $value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        return Carbon::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value, self::TZ);
    }

    /** @return array{left: int, percent: float, end: string}|null days until the end date, and the share of the period still left */
    public function countdown(mixed $start, mixed $end): ?array
    {
        if (!($to = self::date($end))) {
            return null;
        }
        $left = max(0, (int) round(self::today()->diffInDays($to, false)));
        $from = self::date($start);
        $total = $from ? (int) round($from->diffInDays($to, false)) : 0;

        return ['left' => $left, 'percent' => $total > 0 ? round(min(100, $left / $total * 100), 1) : ($left > 0 ? 100.0 : 0.0), 'end' => $to->toDateString()];
    }

    /**
     * The stages a member typed in, and the goal, on one time line.
     *
     * @return array{stages: array, goal: ?array}
     */
    public function timeline(VisaProfile $profile): array
    {
        $details = $profile->details ?? [];
        $month = fn (?string $m) => $m ? self::date($m . '-01') : null;
        $stages = collect($details['stages'] ?? [])->sortBy('start')->values();
        $goalDate = $month($details['goal_date'] ?? null);
        if ($stages->isEmpty()) {
            return ['stages' => [], 'goal' => null];
        }

        $first = $month($stages->first()['start']);
        $last = $stages->map(fn ($s) => $month($s['end'] ?? null) ?? $month($s['start']))->push($goalDate)->filter()->max();
        $span = max(1, $first->diffInDays($last));
        $today = self::today();
        $previousEnd = null;

        $rows = $stages->map(function (array $stage, int $i) use ($stages, $month, $goalDate, $first, $span, $today, &$previousEnd) {
            $from = $month($stage['start']);
            // Without an end date a stage runs until the next one, or the goal.
            $to = $month($stage['end'] ?? null) ?? $month($stages[$i + 1]['start'] ?? null) ?? $goalDate ?? $from->copy()->addYear();
            $length = max(1, $from->diffInDays($to, false));
            $done = max(0, min(1, $from->diffInDays($today, false) / $length));
            // Months with no visa between two stages deserve a warning.
            $gap = $previousEnd && $previousEnd->copy()->addMonthNoOverflow()->lt($from) ? [$previousEnd->format('Y-m'), $from->format('Y-m')] : null;
            $previousEnd = $to;

            return [
                'code' => $stage['code'], 'start' => $from->format('Y-m'), 'end' => $to->format('Y-m'), 'done' => $done, 'gap' => $gap,
                'left' => round($first->diffInDays($from) / $span * 100, 2), 'width' => round(max(2, min(100, $length / $span * 100)), 2),
            ];
        })->all();

        $goal = null;
        if ($goalDate && !empty($details['goal_code'])) {
            $gap = $previousEnd && $previousEnd->copy()->addMonthNoOverflow()->lt($goalDate) ? [$previousEnd->format('Y-m'), $goalDate->format('Y-m')] : null;
            $goal = ['code' => $details['goal_code'], 'date' => $goalDate->format('Y-m'), 'months' => max(0, (int) ceil($today->diffInMonths($goalDate, false))), 'gap' => $gap];
        }

        return ['stages' => $rows, 'goal' => $goal];
    }

    /**
     * How far along each thing the member is tracking, and what to do next.
     *
     * @return array<int, array{label: string, percent: int, hint: ?string}>
     */
    public function readiness(VisaProfile $profile): array
    {
        $d = $profile->details ?? [];
        $t = self::targets();
        $rows = [];
        $add = function (string $label, float $share, ?string $hint) use (&$rows) {
            $percent = (int) floor(max(0, min(1, $share)) * 100);
            $rows[] = ['label' => $label, 'percent' => $percent, 'hint' => $percent < 100 ? $hint : null];
        };

        if ($t['kiip'] > 0) {
            $level = (int) ($d['kiip'] ?? 0);
            $add("KIIP तह {$t['kiip']}", $level / $t['kiip'], 'KIIP तह ' . min($t['kiip'], $level + 1) . ' पूरा गर्नुहोस्');
        }
        // A target of zero means the member or admin has not set one, so no bar is invented.
        $income = (int) ($d['income_target'] ?? 0) ?: (int) $t['income'];
        if ($income > 0) {
            $have = (int) ($d['income'] ?? 0);
            $add('वार्षिक आम्दानी', $have / $income, 'आम्दानी कायम राख्नुहोस्: लक्ष्यसम्म अझै ' . number_format(max(0, $income - $have)) . ' 만원');
        }
        $hours = (int) ($d['volunteer_target'] ?? 0) ?: (int) $t['volunteer'];
        if ($hours > 0) {
            $have = (int) ($d['volunteer'] ?? 0);
            $add('स्वयंसेवा (थप अंक हुन सक्छ)', $have / $hours, 'स्वयंसेवा गर्नुहोस्: अझै ' . max(0, $hours - $have) . ' घण्टा');
        }
        if ($t['checklist']) {
            $missing = array_values(array_diff($t['checklist'], $d['checks'] ?? []));
            $add('कागजात सूची', 1 - count($missing) / count($t['checklist']), 'बाँकी: ' . implode(' · ', $missing));
        }

        return $rows;
    }
}
