<?php

namespace App\Domains\Visa\Services;

use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaRule;
use Illuminate\Support\Collection;

/**
 * Bars for the next visa, the final target and the member's own preparation.
 * A requirement is the member's own number if they set one, otherwise what a path rule says.
 */
class VisaPlan
{
    public const MEASURES = ['income' => ['आम्दानी', ' 만원'], 'kiip' => ['KIIP तह', ''], 'topik' => ['TOPIK तह', ''], 'years_korea' => ['कोरियामा काम/बसाइ', ' वर्ष'], 'months_on_visa' => ['यो भिसामा बिताएको', ' महिना'], 'degree' => ['शिक्षा तह', '']];

    public function __construct(private PathFinder $finder) {}

    /**
     * @param Collection<int, VisaRule> $rules the rules this viewer may see
     * @return array<int, array{key: string, code: string, date: ?string, bars: array, notes: array}>
     */
    public function targets(VisaProfile $profile, Collection $rules): array
    {
        $d = $profile->details ?? [];
        $facts = $this->finder->facts($profile);
        $out = [];
        $from = $profile->visa_code;
        $next = $d['next_code'] ?? null;
        $goal = $d['goal_code'] ?? null;

        foreach (['next' => [$next, $from, $d['next_date'] ?? null], 'goal' => [$goal, $next ?: $from, $d['goal_date'] ?? null]] as $key => [$code, $start, $date]) {
            if (!$code) {
                continue;
            }
            $path = $this->path($rules, $start, $code, $facts);
            $need = [];
            $notes = [];
            $months = 0;
            foreach ($path as $rule) {
                $months += $rule->min_months;
                foreach ($rule->conditionList() as $c) {
                    if ($c['fact'] && $c['op'] === '>=' && isset(self::MEASURES[$c['fact']])) {
                        $need[$c['fact']] = [max($need[$c['fact']][0] ?? 0, $c['value']), 'rule'];
                    } else {
                        $notes[] = $c['label'];
                    }
                }
            }
            // Time already spent only counts towards the first step from the visa held now.
            if ($months && $start === $from) {
                $need['months_on_visa'] = [$months, 'rule'];
            }
            foreach ($d['need'][$key] ?? [] as $measure => $value) {
                if (isset(self::MEASURES[$measure]) && (int) $value > 0) {
                    $need[$measure] = [(int) $value, 'mine'];
                }
            }

            $bars = [];
            foreach (array_keys(self::MEASURES) as $measure) {
                if (isset($need[$measure])) {
                    $bars[] = $this->bar($measure, $facts[$measure] ?? null, $need[$measure][0], $need[$measure][1]);
                }
            }
            $out[] = ['key' => $key, 'code' => $code, 'date' => $date, 'bars' => $bars, 'notes' => array_values(array_unique($notes))];
        }

        return $out;
    }

    /**
     * The preparation diagram: what the member has now against the final target's needs,
     * falling back to their own or the site's shared targets.
     *
     * @return array{bars: array, age: ?int}
     */
    public function preparation(VisaProfile $profile, array $targets): array
    {
        $d = $profile->details ?? [];
        $facts = $this->finder->facts($profile);
        $shared = VisaProgress::targets();
        $needs = [];
        foreach ($targets as $target) {
            foreach ($target['bars'] as $bar) {
                $needs[$bar['measure']] = $bar['raw']; // the final target comes last and wins
            }
        }

        $bars = [];
        $gni = (int) $shared['gni'];
        if (isset($facts['income']) && $gni) {
            $percent = (int) round($facts['income'] / $gni * 100);
            $bars[] = ['measure' => 'gni', 'label' => 'आम्दानी (GNI को %)', 'have' => $percent . '%', 'need' => '100%', 'percent' => min(100, $percent), 'source' => 'site'];
        }
        $defaults = ['income' => (int) ($d['income_target'] ?? 0) ?: (int) $shared['income'], 'kiip' => (int) $shared['kiip']];
        foreach (['income', 'kiip', 'topik', 'years_korea', 'degree'] as $measure) {
            $need = (int) ($needs[$measure] ?? $defaults[$measure] ?? 0);
            if (isset($facts[$measure]) || $need) {
                $bars[] = $this->bar($measure, $facts[$measure] ?? null, $need, isset($needs[$measure]) ? 'rule' : 'site');
            }
        }

        // How much of the time from arrival to the target month has passed.
        $start = VisaProgress::date($d['entry_date'] ?? (isset($d['stages'][0]) ? $d['stages'][0]['start'] . '-01' : null));
        $end = VisaProgress::date(isset($d['goal_date']) ? $d['goal_date'] . '-01' : null);
        if ($start && $end && $end->gt($start)) {
            $percent = (int) round(max(0, min(1, $start->diffInDays(VisaProgress::today(), false) / $start->diffInDays($end))) * 100);
            $bars[] = ['measure' => 'time', 'label' => 'लक्ष्य वर्ष ' . $end->year, 'have' => $percent . '% समय बित्यो', 'need' => null, 'percent' => $percent, 'source' => 'mine'];
        }

        return ['bars' => $bars, 'age' => $facts['age'] ?? null];
    }

    private function bar(string $measure, ?int $have, int $need, string $source): array
    {
        [$label, $unit] = self::MEASURES[$measure];
        $show = fn (int $v) => $measure === 'degree' ? (VisaProgress::DEGREES[$v] ?? $v) : number_format($v) . $unit;

        return [
            'measure' => $measure, 'raw' => $need, 'label' => $label, 'have' => $have === null ? '—' : $show($have), 'need' => $need ? $show($need) : null,
            'percent' => $have === null || !$need ? 0 : (int) min(100, round($have / $need * 100)), 'source' => $source,
        ];
    }

    private function path(Collection $rules, ?string $from, string $to, array $facts): array
    {
        if (!$from || $from === $to) {
            return [];
        }
        $route = $this->finder->find($rules, $from, $to, $facts)['routes'][0] ?? null;

        return $route ? array_column($route['steps'], 'rule') : [];
    }
}
