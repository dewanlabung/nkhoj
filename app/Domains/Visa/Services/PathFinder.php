<?php

namespace App\Domains\Visa\Services;

use App\Domains\Visa\Models\VisaProfile;
use Illuminate\Support\Collection;

/** Finds ways from one visa to another using only the rules it is given. No guessing, no AI. */
class PathFinder
{
    private const MAX_STEPS = 5;

    /** Facts about a member. A fact that is not known is left out, never assumed. */
    public function facts(?VisaProfile $profile): array
    {
        if (!$profile) {
            return [];
        }
        $d = $profile->details ?? [];
        $facts = [];
        foreach (['age', 'kiip', 'topik', 'income', 'degree'] as $key) {
            if (isset($d[$key]) && $d[$key] !== '') {
                $facts[$key] = (int) $d[$key];
            }
        }
        $facts['married'] = empty($d['married']) ? 0 : 1;

        $today = VisaProgress::today();
        $stages = collect($d['stages'] ?? [])->sortBy('start');
        $monthsSince = fn (string $month) => max(0, (int) floor(\Illuminate\Support\Carbon::parse($month . '-01', VisaProgress::TZ)->diffInMonths($today, false)));
        if ($first = $stages->first()) {
            $facts['years_korea'] = intdiv($monthsSince($first['start']), 12);
        }
        if ($current = $stages->where('code', $profile->visa_code)->last()) {
            $facts['months_on_visa'] = $monthsSince($current['start']);
        }

        return $facts;
    }

    /**
     * @return array{routes: array<int, array{months: int, steps: array}>, forbidden: bool}
     *         the quickest route first, then up to two that start differently
     */
    public function find(Collection $rules, string $from, string $to, array $facts): array
    {
        // Marriage is a life event, never a suggestion: it counts only when the member says it applies.
        $usable = $rules->where('status', '!=', 'forbidden')->filter(fn ($r) => !empty($facts['married']) || !$r->needsMarriage())->groupBy('from_code');
        $forbidden = $rules->contains(fn ($r) => $r->status === 'forbidden' && $r->from_code === $from && $r->to_code === $to);
        if ($from === $to) {
            return ['routes' => [], 'forbidden' => false];
        }

        $found = [];
        $walk = function (string $at, array $seen, array $path) use (&$walk, &$found, $usable, $to) {
            foreach ($usable[$at] ?? [] as $rule) {
                if (isset($seen[$rule->to_code]) || count($found) >= 200) {
                    continue;
                }
                $next = [...$path, $rule];
                if ($rule->to_code === $to) {
                    $found[] = $next;
                } elseif (count($next) < self::MAX_STEPS) {
                    $walk($rule->to_code, $seen + [$rule->to_code => true], $next);
                }
            }
        };
        $walk($from, [$from => true], []);

        $months = fn (array $path) => array_sum(array_map(fn ($r) => $r->min_months, $path));
        usort($found, fn ($a, $b) => [$months($a), count($a)] <=> [$months($b), count($b)]);

        $routes = [];
        foreach ($found as $path) {
            $first = $path[0]->to_code;
            if (isset($routes[$first])) {
                continue;
            }
            $routes[$first] = ['months' => $months($path), 'steps' => array_map(fn ($rule) => [
                'rule' => $rule,
                'conditions' => array_map(fn ($c) => $c + $this->check($c, $facts), $rule->conditionList()),
            ], $path)];
            if (count($routes) === 3) {
                break;
            }
        }

        return ['routes' => array_values($routes), 'forbidden' => $forbidden];
    }

    /** @return array{state: string, gap: ?int} met, short or unknown */
    private function check(array $condition, array $facts): array
    {
        if (!$condition['fact'] || !array_key_exists($condition['fact'], $facts)) {
            return ['state' => 'unknown', 'gap' => null];
        }
        $have = $facts[$condition['fact']];
        $met = $condition['op'] === '>=' ? $have >= $condition['value'] : $have <= $condition['value'];

        return ['state' => $met ? 'met' : 'short', 'gap' => !$met && $condition['op'] === '>=' && $condition['fact'] !== 'married' ? $condition['value'] - $have : null];
    }
}
