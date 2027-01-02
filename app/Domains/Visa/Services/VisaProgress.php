<?php

namespace App\Domains\Visa\Services;

use App\Domains\Visa\Models\VisaProfile;
use App\Services\SiteSettingsService;
use Illuminate\Support\Carbon;

/** Turns a member's saved dates and answers into what the page draws. */
class VisaProgress
{
    public const TZ = 'Asia/Seoul';

    public const DEGREES = ['डिग्री छैन', 'डिप्लोमा (전문학사)', 'स्नातक', 'स्नातकोत्तर', 'विद्यावारिधि'];

    /** What the goal is measured against. The admin changes these; they are not official rules. */
    public static function targets(): array
    {
        return (app(SiteSettingsService::class)->get()['visa'] ?? []) + [
            'income' => 0,
            'volunteer' => 0,
            'kiip' => 5,
            'gni' => 0,            // Korea's GNI per person in 만원; 0 measures income against the member's own target
            'assets' => 0,         // 만원; 0 means no shared target
            'mismatch_days' => 30, // warn when the visa and contract end further apart than this
            // "word in a notice = visa codes", how the daily watcher picks notices to read.
            'watch_words' => ['숙련기능인력 = E-7-4', '지역특화 = F-2-R, E-7-4R', '영주자격 = F-5', '영주권 = F-5', '비전문취업 = E-9', '고용허가제 = E-9', '외국인 유학생 = D-2', '결혼이민 = F-6'],
            // "Nepali = official Korean name", the record of terms the site uses.
            'terms' => [
                'भिसा = 사증',
                'भिसा स्थिति = 체류자격',
                'राष्ट्रिय प्राविधिक प्रमाणपत्र = 국가기술자격',
                'बसाइ अवधि = 체류기간',
                'म्याद थप अनुमति = 체류기간 연장허가',
                'भिसा परिवर्तन अनुमति = 체류자격 변경허가',
                'तोकिएभन्दा बाहिरको काम गर्ने अनुमति = 체류자격 외 활동허가',
                'पुनः प्रवेश अनुमति = 재입국허가',
                'विदेशी दर्ता = 외국인등록',
                'विदेशी दर्ता कार्ड = 외국인등록증',
                'बसोबास ठेगाना परिवर्तन सूचना = 체류지 변경신고',
                'कार्यस्थल परिवर्तन = 근무처 변경',
                'एकीकृत आवेदन फारम = 통합신청서',
                'राहदानी = 여권',
                'फोटो = 사진',
                'दस्तुर = 수수료',
                'रोजगार करारपत्र = 근로계약서',
                'व्यवसाय दर्ता प्रमाणपत्र = 사업자등록증',
                'आम्दानी प्रमाणपत्र = 소득금액증명',
                'कर तिरेको प्रमाणपत्र = 납세증명서',
                'स्वास्थ्य बीमा शुल्क भुक्तानी प्रमाण = 건강보험료 납부확인서',
                'आपराधिक रेकर्ड प्रमाणपत्र = 범죄경력증명서',
                'बैंक ब्यालेन्स प्रमाणपत्र = 잔고증명서',
                'घर भाडा करार = 임대차계약서',
                'अध्ययनरत प्रमाणपत्र = 재학증명서',
                'दीक्षान्त प्रमाणपत्र = 졸업증명서',
                'अंकपत्र = 성적증명서',
                'पारिवारिक सम्बन्ध प्रमाणपत्र = 가족관계증명서',
                'विवाह सम्बन्ध प्रमाणपत्र = 혼인관계증명서',
                'सिफारिस पत्र = 추천서',
                'स्थायी बसोबास = 영주',
                'नागरिकता प्राप्ति = 귀화',
                'सामाजिक एकीकरण कार्यक्रम = 사회통합프로그램 KIIP',
                'कोरियन भाषा दक्षता परीक्षा = 한국어능력시험 TOPIK',
                'रोजगार अनुमति प्रणाली = 고용허가제 EPS',
                'अध्यागमन कार्यालय = 출입국·외국인관서',
                'विदेशी सहायता केन्द्र (1345) = 외국인종합안내센터',
            ],
            'routes' => [
                'रोजगार भिसा: E-9 > E-7-4 > F-2-R > F-5',
                'रोजगार भिसा (क्षेत्रीय): E-9 > E-7-4R > F-2-R > F-5',
                'विद्यार्थी भिसा: D-4 > D-2 > F-2-R > F-5',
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

    /** @return array<int, array{ne: string, ko: string}> */
    public static function terms(): array
    {
        return collect(self::targets()['terms'])->map(function (string $line) {
            [$ne, $ko] = array_pad(array_map('trim', explode('=', $line, 2)), 2, '');

            return compact('ne', 'ko');
        })->filter(fn ($t) => $t['ne'] !== '' && $t['ko'] !== '')->values()->all();
    }

    public static function today(): Carbon
    {
        return Carbon::parse(now(self::TZ)->toDateString(), self::TZ);
    }

    public static function date(mixed $value): ?Carbon
    {
        if (!$value) {
            return null;
        }

        return Carbon::parse($value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value, self::TZ);
    }

    /** @return array{left: int, percent: float, end: string, expired: bool, parts: array{int, int, int}}|null days until the end date, and the share of the period still left */
    public function countdown(mixed $start, mixed $end): ?array
    {
        if (!($to = self::date($end))) {
            return null;
        }
        $left = max(0, (int) round(self::today()->diffInDays($to, false)));
        $from = self::date($start);
        $total = $from ? (int) round($from->diffInDays($to, false)) : 0;

        $span = $left > 0 ? self::today()->diff($to) : null;

        return [
            'left' => $left, 'percent' => $total > 0 ? round(min(100, $left / $total * 100), 1) : ($left > 0 ? 100.0 : 0.0), 'end' => $to->toDateString(),
            'expired' => $to->lt(self::today()), 'parts' => $span ? [$span->y, $span->m, $span->d] : [0, 0, 0],
        ];
    }

    /**
     * Whether the visa and the labour contract end too far apart, or the member says they do not match.
     *
     * @return array{ticked: bool, days: ?int}|null
     */
    public function mismatch(VisaProfile $profile): ?array
    {
        $ticked = !empty($profile->details['mismatch']);
        $visa = self::date($profile->visa_end);
        $contract = self::date($profile->contract_end);
        $days = $visa && $contract ? (int) abs(round($visa->diffInDays($contract, false))) : null;

        return $ticked || ($days !== null && $days > (int) self::targets()['mismatch_days']) ? ['ticked' => $ticked, 'days' => $days] : null;
    }

    /**
     * One row per year the member recorded, each measure as a share of its target so they fit one axis.
     * A measure without data or a target is null and draws no bar.
     *
     * @return array{rows: array, incomeLabel: string}
     */
    public function years(VisaProfile $profile): array
    {
        $d = $profile->details ?? [];
        $t = self::targets();
        $years = $d['years'] ?? [];
        // Someone who filled in their values before years existed still gets a chart.
        if (!$years && (isset($d['income']) || isset($d['kiip']) || isset($d['degree']) || isset($d['assets']))) {
            $years[self::today()->year] = ['visa' => $profile->visa_code] + $d;
        }
        ksort($years);

        $gni = (int) $t['gni'];
        $incomeBase = $gni ?: ((int) ($d['income_target'] ?? 0) ?: (int) $t['income']);
        $assetBase = (int) ($d['assets_target'] ?? 0) ?: (int) $t['assets'];
        $share = fn (mixed $value, int $base) => $value === null || $value === '' || $base <= 0 ? null : (int) round((int) $value / $base * 100);

        $rows = [];
        foreach ($years as $year => $y) {
            $kiip = $y['kiip'] ?? null;
            $topik = $y['topik'] ?? null;
            $values = [
                'income' => $share($y['income'] ?? null, $incomeBase),
                'korean' => $kiip !== null ? $share($kiip, max(1, (int) $t['kiip'])) : $share($topik, 6),
                'assets' => $share($y['assets'] ?? null, $assetBase),
                'degree' => $share($y['degree'] ?? null, 4),
            ];
            $known = array_filter($values, fn ($v) => $v !== null);
            $raw = fn (string $key, string $unit) => isset($y[$key]) && $y[$key] !== '' ? number_format((int) $y[$key]) . $unit : '—';
            $rows[] = [
                'year' => (int) $year, 'visa' => $y['visa'] ?? null, 'values' => $values,
                'average' => $known ? (int) round(array_sum(array_map(fn ($v) => min(100, $v), $known)) / count($known)) : null,
                'raw' => [
                    'income' => $raw('income', ' 만원'),
                    'korean' => 'KIIP ' . ($kiip ?? '—') . ' · TOPIK ' . ($topik ?? '—'),
                    'assets' => $raw('assets', ' 만원'),
                    'degree' => isset($y['degree']) && $y['degree'] !== '' ? self::DEGREES[(int) $y['degree']] ?? '—' : '—',
                ],
            ];
        }

        return ['rows' => $rows, 'incomeLabel' => $gni ? 'आम्दानी (GNI %)' : 'आम्दानी (लक्ष्यको %)'];
    }

    /** The figures compared from one visa to the next. */
    public const GROWTH = ['income', 'kiip', 'topik', 'assets'];

    /**
     * One entry for each visa on the member's road. Finished visas and the current one hold what
     * happened; later ones hold the member's plan, or else what that visa asks for.
     *
     * @param  array  $plans  next and goal targets from VisaPlan, when the caller has them
     * @return array<int, array>
     */
    public function byVisa(VisaProfile $profile, array $plans = []): array
    {
        $d = $profile->details ?? [];
        $nodes = collect($this->road($profile, $this->timeline($profile))['nodes'])->where('code', '!=', '✈')->values();
        // Someone who has not typed their stages still gets a bar for the visa they hold.
        if ($profile->visa_code && !$nodes->contains('state', 'now')) {
            $at = $nodes->search(fn ($n) => $n['state'] !== 'done');
            $nodes->splice($at === false ? $nodes->count() : $at, 0, [['code' => $profile->visa_code, 'when' => $profile->visa_start?->format('Y-m') ?? self::today()->format('Y-m'), 'state' => 'now', 'note' => '']]);
        }
        $needs = [];
        foreach (['next' => $d['next_code'] ?? null, 'goal' => $d['goal_code'] ?? null] as $key => $code) {
            $bars = collect($plans)->firstWhere('key', $key)['bars'] ?? [];
            if ($code) {
                $needs[$code] = array_filter(array_column($bars, 'raw', 'measure') ?: ($d['need'][$key] ?? []));
            }
        }

        return $nodes->map(function (array $node, int $i) use ($d, $nodes, $needs) {
            $future = in_array($node['state'], ['next', 'plan', 'goal'], true);
            $from = (int) substr($node['when'], 0, 4);
            $until = isset($nodes[$i + 1]) ? (int) substr($nodes[$i + 1]['when'], 0, 4) : 0;
            $saved = $d['visas'][$node['code']] ?? [];
            if ($node['state'] === 'now') {
                // Today's figures are the current visa's.
                $saved = array_intersect_key($d, array_flip(self::GROWTH)) + $saved;
            } elseif (!$future) {
                // Figures saved by year before: the latest one inside this visa's time.
                foreach (collect($d['years'] ?? [])->sortKeysDesc() as $year => $values) {
                    if ($year >= $from && ($until === 0 || $year < $until)) {
                        $saved += $values;
                    }
                }
            }

            $row = ['code' => $node['code'], 'when' => $node['when'], 'state' => $node['state'], 'future' => $future,
                'spent' => $until && $from ? max(0, $until - $from) : null, 'needed' => []];
            foreach (self::GROWTH as $key) {
                $row[$key] = isset($saved[$key]) && $saved[$key] !== '' ? (int) $saved[$key] : null;
                if ($future && $row[$key] === null && !empty($needs[$node['code']][$key])) {
                    $row[$key] = (int) $needs[$node['code']][$key];
                    $row['needed'][] = $key;
                }
            }

            return $row;
        })->all();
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
     * The stops on a member's road: planned stages, the next step and the final goal.
     * A next step that is already planned for later is one stop, not two.
     *
     * @return array{nodes: array, planned: bool, clash: ?string}
     */
    public function road(?VisaProfile $profile, array $timeline): array
    {
        $details = $profile?->details ?? [];
        $stages = collect($timeline['stages']);
        $goal = $timeline['goal'];
        $nextCode = $details['next_code'] ?? null;
        $nextDate = $details['next_date'] ?? null;
        $at = $nextCode ? $stages->search(fn ($s) => $s['code'] === $nextCode && $s['done'] <= 0) : false;

        $nodes = collect(empty($details['entry_date']) ? [] : [['code' => '✈', 'when' => substr($details['entry_date'], 0, 7), 'state' => 'done', 'note' => 'कोरिया प्रवेश']])
            ->concat($stages->map(fn ($s, $i) => ['code' => $s['code'], 'when' => $s['start'], 'state' => $i === $at ? 'next' : ($s['done'] >= 1 ? 'done' : ($s['done'] > 0 ? 'now' : 'plan')), 'note' => $i === $at ? 'अर्को कदम' : $s['end'] . ' सम्म']));
        if ($nextCode && $at === false) {
            $nodes->push(['code' => $nextCode, 'when' => $nextDate ?? '—', 'state' => 'next', 'note' => 'अर्को कदम']);
        }
        if ($goal) {
            $nodes->push(['code' => $goal['code'], 'when' => $goal['date'], 'state' => 'goal', 'note' => $goal['months'] . ' महिना बाँकी']);
        }
        $start = $at === false ? null : $stages[$at]['start'];

        return ['nodes' => $nodes->all(), 'planned' => $at !== false, 'clash' => $start && $nextDate && substr($nextDate, 0, 7) !== $start ? $start : null];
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
