<?php

namespace App\Domains\Visa\Services;

use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaType;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Scores a survey from the points the admin gave it, and remembers a member's answers.
 * Only the admin's numbers decide a score; no AI is involved.
 */
class VisaSurvey
{
    /** Answers that also belong to the member's profile, with the range each may take. */
    public const NUMBERS = ['age' => [15, 100], 'kiip' => [0, 5], 'topik' => [0, 6], 'degree' => [0, 4], 'income' => [0, 1000000], 'volunteer' => [0, 100000],
        'assets' => [0, 100000000], 'investment' => [0, 100000000], 'home_deposit' => [0, 100000000]];
    /** Things nobody can improve, so they are never suggested. */
    private const FIXED = ['age', 'entry_date', 'visa_code', 'goal_code'];
    public const MIN_GROUP = 10;

    /** Answers are kept by question, not position, so editing a survey does not misread them. */
    public static function id(array $question): string
    {
        return $question['key'] ?? 'q' . substr(md5($question['text']), 0, 10);
    }

    /**
     * Keeps only answers that fit their question.
     *
     * @param array<int|string, mixed> $input answers by question position
     * @return array<string, mixed> answers by question id
     */
    public function clean(VisaQuiz $quiz, array $input): array
    {
        $codes = null;
        $out = [];
        $errors = [];
        foreach ($quiz->questions as $i => $q) {
            $raw = $input[$i] ?? null;
            if ($raw === null || $raw === '' || $raw === []) {
                continue;
            }
            $type = $q['type'] ?? 'choice';
            $value = null;
            if (is_string($raw) && in_array($type, ['number', 'date'], true)) {
                // Nepali digits, commas and spaces are fine to type.
                $raw = preg_replace('/[,\s]/u', '', strtr($raw, array_combine(['०', '१', '२', '३', '४', '५', '६', '७', '८', '९'], range(0, 9))));
            }
            if ($type === 'multi') {
                $allowed = array_column($q['options'], 'value');
                $value = array_values(array_intersect($allowed ?: array_column($q['options'], 'label'), array_filter((array) $raw, 'is_string')));
            } elseif (!is_scalar($raw)) {
                $value = null;
            } elseif ($type === 'choice') {
                $value = in_array((string) $raw, array_map(fn ($o) => self::value($o), $q['options']), true) ? (string) $raw : null;
            } elseif ($type === 'number') {
                $value = preg_match('/^\d{1,9}$/', (string) $raw) ? (int) $raw : null;
            } elseif ($type === 'visa') {
                $codes ??= VisaType::pluck('code')->all();
                $value = in_array($raw, $codes, true) ? $raw : null;
            } elseif ($type === 'date') {
                $value = VisaProgress::date((string) $raw) && (string) $raw > '1990-01-01' && (string) $raw < '2100-01-01' ? (string) $raw : null;
            } else {
                $value = mb_substr(trim(strip_tags((string) $raw)), 0, 150);
            }
            $range = self::NUMBERS[$q['key'] ?? ''] ?? null;
            if ($value !== null && $range && is_numeric($value) && ($value < $range[0] || $value > $range[1])) {
                $value = null;
            }
            if ($value === null) {
                $hint = $type === 'number' ? ($range ? "{$range[0]} देखि " . number_format($range[1]) . ' सम्मको पूरा संख्या लेख्नुहोस्।' : 'पूरा संख्या मात्र लेख्नुहोस्।')
                    : ($type === 'date' ? 'मिति YYYY-MM-DD जस्तै लेख्नुहोस्।' : '');
                $errors["answers.$i"] = trim("“{$q['text']}” को उत्तर मिलेन। $hint");
            } elseif ($value !== '' && $value !== []) {
                $out[self::id($q)] = $value;
            }
        }
        foreach (['visa', 'contract'] as $what) {
            if (isset($out["{$what}_start"], $out["{$what}_end"]) && $out["{$what}_end"] < $out["{$what}_start"]) {
                $errors['answers'] = 'सकिने मिति सुरु मितिभन्दा पछि हुनुपर्छ।';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $out;
    }

    /**
     * @return array{total: int, max: int, pass: int, steps: array, next: array, answered: int}
     */
    public function score(VisaQuiz $quiz, array $answers): array
    {
        $total = $max = $answered = 0;
        $blocked = [];
        $steps = [];
        $next = [];
        foreach ($quiz->questions as $q) {
            $answer = $answers[self::id($q)] ?? null;
            $answered += $answer !== null ? 1 : 0;
            [$got, $most, $best] = $this->points($q, $answer);
            $chosen = $answer === null ? [] : array_map('strval', (array) $answer);
            $barred = collect($q['options'] ?? [])->contains(fn ($o) => !empty($o['block']) && in_array(self::value($o), $chosen, true));
            // A condition that was not answered is not met either.
            $needed = isset($q['min']) ? $got < $q['min'] : $answer === null && collect($q['options'] ?? [])->contains('block', true);
            if ($barred || $needed) {
                $blocked[] = $q['text'] . (isset($q['min']) ? " (कम्तीमा {$q['min']} अंक)" : '');
            }
            $total += $got;
            $max += $most;
            $step = $q['step'] ?? 'प्रश्नहरू';
            $steps[$step] ??= ['label' => $step, 'got' => 0, 'max' => 0];
            $steps[$step]['got'] += $got;
            $steps[$step]['max'] += $most;
            if ($most > $got && !in_array($q['key'] ?? '', self::FIXED, true)) {
                $next[] = ['question' => $q['text'], 'aim' => $best, 'gain' => $most - $got, 'step' => $step];
            }
        }
        // A capped step (bonus points) never counts for more than its limit.
        $room = [];
        foreach ($quiz->questions as $q) {
            if (isset($q['cap'])) {
                $step = $q['step'] ?? 'प्रश्नहरू';
                $total -= max(0, $steps[$step]['got'] - $q['cap']);
                $max -= max(0, $steps[$step]['max'] - $q['cap']);
                $room[$step] = max(0, $q['cap'] - $steps[$step]['got']);
                $steps[$step]['got'] = min($steps[$step]['got'], $q['cap']);
                $steps[$step]['max'] = min($steps[$step]['max'], $q['cap']);
            }
        }
        $next = array_values(array_filter(array_map(function ($n) use ($room) {
            $n['gain'] = min($n['gain'], $room[$n['step']] ?? $n['gain']);

            return $n['gain'] > 0 ? $n : null;
        }, $next)));
        usort($next, fn ($a, $b) => $b['gain'] <=> $a['gain']);

        return ['total' => $total, 'max' => $max, 'pass' => (int) $quiz->pass_score, 'steps' => array_values($steps), 'next' => array_slice($next, 0, 3), 'answered' => $answered, 'blocked' => $blocked,
            'passed' => $quiz->pass_score > 0 && $total >= $quiz->pass_score && !$blocked];
    }

    private static function value(array $option): string
    {
        return (string) ($option['value'] ?? $option['label']);
    }

    /** @return array{int, int, ?string} points earned, most possible, and the answer that earns most */
    private function points(array $q, mixed $answer): array
    {
        $options = $q['options'] ?? [];
        if (!$options) {
            return [0, 0, null];
        }
        $type = $q['type'] ?? 'choice';
        $best = collect($options)->sortByDesc('points')->first();
        if ($type === 'multi') {
            $chosen = (array) $answer;
            $got = collect($options)->filter(fn ($o) => in_array(self::value($o), $chosen, true))->sum('points');
            $missing = collect($options)->reject(fn ($o) => in_array(self::value($o), $chosen, true))->sortByDesc('points')->first();

            return [(int) $got, (int) collect($options)->sum(fn ($o) => max(0, $o['points'])), $missing['label'] ?? null];
        }
        $got = 0;
        if ($answer !== null) {
            $match = collect($options)->first(fn ($o) => $type === 'number'
                ? ($o['min'] === null || $answer >= $o['min']) && ($o['max'] === null || $answer <= $o['max'])
                : self::value($o) === (string) $answer);
            $got = (int) ($match['points'] ?? 0);
        }

        return [$got, max(0, (int) $best['points']), $best['label']];
    }

    /**
     * What is known now, by question. The profile is newer than an old answer when a value was changed in a dialog.
     *
     * @return array<string, mixed>
     */
    public function known(?VisaProfile $profile, VisaQuiz $quiz): array
    {
        if (!$profile) {
            return [];
        }
        $saved = $profile->details['survey'][$quiz->slug]['answers'] ?? [];
        $own = ['visa_code' => $profile->visa_code] + ($profile->details ?? []);
        foreach (['visa_start', 'visa_end', 'contract_start', 'contract_end'] as $column) {
            $own[$column] = $profile->{$column}?->format('Y-m-d');
        }
        $out = [];
        foreach ($quiz->questions as $q) {
            $value = $own[$q['key'] ?? ''] ?? $saved[self::id($q)] ?? null;
            if ($value !== null && $value !== '' && $value !== []) {
                $out[self::id($q)] = $value;
            }
        }

        return $out;
    }

    /**
     * The member's own record: every profile survey answer, custom questions included, and their test points.
     *
     * @return array{groups: array, points: array, missing: int}|null
     */
    public function portfolio(?VisaProfile $profile): ?array
    {
        $tests = $profile?->details['survey'] ?? [];
        $survey = VisaQuiz::where('slug', 'profile')->first();
        if (!$profile || !$survey) {
            return null;
        }
        $known = $this->known($profile, $survey);
        $groups = [];
        foreach ($survey->questions as $q) {
            if (($value = $known[self::id($q)] ?? null) === null) {
                continue;
            }
            if (in_array($q['type'] ?? 'choice', ['choice', 'multi'], true)) {
                $labels = collect($q['options'])->mapWithKeys(fn ($o) => [self::value($o) => $o['label']]);
                $value = collect((array) $value)->map(fn ($v) => $labels[(string) $v] ?? $v)->implode(', ');
            }
            $groups[$q['step'] ?? 'विवरण'][] = ['label' => $q['text'], 'value' => $value];
        }
        $points = [];
        foreach (VisaQuiz::whereIn('slug', array_keys($tests))->where('slug', '!=', 'profile')->where('is_active', true)->orderBy('title')->get() as $quiz) {
            $score = $this->score($quiz, $tests[$quiz->slug]['answers']);
            $points[] = ['slug' => $quiz->slug, 'title' => $quiz->title] + array_intersect_key($score, array_flip(['total', 'max', 'pass', 'passed']));
        }

        return $groups || $points ? ['groups' => $groups, 'points' => $points, 'missing' => count($survey->questions) - count($known)] : null;
    }

    /** Saves the answers with the profile and copies the known ones into its own fields. */
    public function save(int $userId, VisaQuiz $quiz, array $answers): VisaProfile
    {
        return DB::transaction(function () use ($userId, $quiz, $answers) {
            $profile = VisaProfile::where('user_id', $userId)->lockForUpdate()->first() ?? new VisaProfile(['user_id' => $userId]);
            $details = $profile->details ?? [];
            $details['survey'][$quiz->slug] = ['answers' => $answers, 'at' => VisaProgress::today()->toDateString()];
            if (isset($answers['visa_code'])) {
                $profile->visa_code = $answers['visa_code'];
            }
            $measures = [];
            foreach (array_keys(self::NUMBERS) as $key) {
                if (isset($answers[$key]) && is_numeric($answers[$key])) {
                    $details[$key] = (int) $answers[$key];
                    if (in_array($key, ['income', 'kiip', 'topik', 'degree', 'assets'], true)) {
                        $measures[$key] = (int) $answers[$key];
                    }
                }
            }
            foreach (['goal_code', 'next_code', 'entry_date', 'faculty', 'certs', 'cert_national', 'recommend_local'] as $key) {
                if (isset($answers[$key])) {
                    $details[$key] = $answers[$key];
                }
            }
            foreach (['next_date', 'goal_date'] as $key) {
                if (isset($answers[$key])) {
                    $details[$key] = substr($answers[$key], 0, 7);
                }
            }
            $ends = [$profile->visa_end?->format('Y-m-d'), $profile->contract_end?->format('Y-m-d')];
            $profile->fill(array_intersect_key($answers, array_flip(['visa_start', 'visa_end', 'contract_start', 'contract_end'])));
            if ($ends !== [$profile->visa_end?->format('Y-m-d'), $profile->contract_end?->format('Y-m-d')]) {
                $profile->reminded = null; // new dates get new reminders
            }
            if ($measures) {
                $year = VisaProgress::today()->year;
                $details['years'][$year] = array_merge($details['years'][$year] ?? ['visa' => $profile->visa_code], $measures);
            }
            if (isset($answers['visa_end'], $answers['contract_end']) && $answers['visa_end'] === $answers['contract_end']) {
                unset($details['mismatch']); // an older "they differ" tick no longer applies
            }
            $profile->details = $details;
            $profile->save();

            return $profile;
        });
    }

    /**
     * Totals across members, with no names. A group smaller than ten is not shown, so nobody can be picked out.
     *
     * @return array{people: int, groups: array<string, array<string, ?int>>}
     */
    public function insights(): array
    {
        $people = 0;
        $counts = ['अहिलेको भिसा' => [], 'लक्ष्य भिसा' => [], 'KIIP तह' => [], 'शिक्षा' => [], 'सबैभन्दा बढी थप्न सकिने कुरा' => []];
        $quizzes = VisaQuiz::all()->keyBy('slug');
        VisaProfile::query()->chunkById(200, function ($profiles) use (&$people, &$counts, $quizzes) {
            foreach ($profiles as $profile) {
                $d = $profile->details ?? [];
                $people++;
                $add = function (string $group, mixed $value) use (&$counts) {
                    if ($value !== null && $value !== '') {
                        $counts[$group][$value] = ($counts[$group][$value] ?? 0) + 1;
                    }
                };
                $add('अहिलेको भिसा', $profile->visa_code);
                $add('लक्ष्य भिसा', $d['goal_code'] ?? null);
                $add('KIIP तह', $d['kiip'] ?? null);
                $add('शिक्षा', isset($d['degree']) ? (VisaProgress::DEGREES[$d['degree']] ?? null) : null);
                foreach ($d['survey'] ?? [] as $slug => $saved) {
                    if ($quiz = $quizzes->get($slug)) {
                        $add('सबैभन्दा बढी थप्न सकिने कुरा', $this->score($quiz, $saved['answers'])['next'][0]['question'] ?? null);
                    }
                }
            }
        });

        return [
            'people' => $people,
            'groups' => collect($counts)->map(fn ($rows) => collect($rows)->filter(fn ($n) => $n >= self::MIN_GROUP)->sortDesc()->take(8)->all())->all(),
        ];
    }
}
