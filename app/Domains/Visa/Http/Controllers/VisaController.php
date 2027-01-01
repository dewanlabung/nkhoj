<?php

namespace App\Domains\Visa\Http\Controllers;

use App\Domains\Blog\Models\Category;
use App\Domains\Blog\Models\Poll;
use App\Domains\Blog\Models\Post;
use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaRule;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\PathFinder;
use App\Domains\Visa\Services\VisaNoticeWatch;
use App\Domains\Visa\Services\VisaPlan;
use App\Domains\Visa\Services\VisaAdvisor;
use App\Domains\Visa\Services\VisaSurvey;
use App\Domains\Visa\Services\VisaProgress;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VisaController extends Controller
{
    public const MAX_STAGES = 6;

    public function index(VisaProgress $progress, PathFinder $finder, VisaPlan $planner)
    {
        $profile = auth()->check() ? VisaProfile::firstWhere('user_id', auth()->id()) : null;

        return view('visa.index', $this->overview($profile, $progress, $finder, $planner) + ['guide' => $this->guide()]);
    }

    /** What the Visa Guide topic holds, limited to what this visitor may see. */
    private function guide(): array
    {
        $topic = Category::where('slug', 'visa-guide')->first();
        if (!$topic) {
            return ['posts' => collect(), 'questions' => collect(), 'polls' => collect()];
        }
        $ids = $topic->children()->pluck('id')->push($topic->id);

        return [
            'posts'     => Post::published()->visibleTo(auth()->user())->whereIn('category_id', $ids)->latest('published_at')->limit(30)->get(['id', 'slug', 'title', 'thumbnail_url']),
            'questions' => $topic->questions()->where('status', '!=', 'pending')->withCount('answers')->latest()->limit(6)->get(),
            'polls'     => Poll::whereIn('category_id', $ids)->latest()->limit(20)->get()->filter(fn ($p) => $p->canBeSeenBy(auth()->user()))->take(6)->values(),
        ];
    }

    /** Everything the charts and dialogs need, shared by the visa centre and a survey result. */
    private function overview(?VisaProfile $profile, VisaProgress $progress, PathFinder $finder, VisaPlan $planner): array
    {
        $goal = $profile?->details['goal_code'] ?? null;
        $preview = (bool) auth()->user()?->isAdmin();
        $rules = $preview ? VisaRule::where('is_active', true)->get() : VisaRule::visible()->get();
        $routes = $profile?->visa_code && $goal ? $finder->find($rules, $profile->visa_code, $goal, $finder->facts($profile))['routes'] : [];
        $plans = $profile ? $planner->targets($profile, $rules) : [];

        return [
            'mismatch'  => $profile ? $progress->mismatch($profile) : null,
            'chart'     => $profile ? $progress->years($profile) : ['rows' => [], 'incomeLabel' => ''],
            'suggested' => $routes,
            'plans'     => $plans,
            'byVisa'    => $profile ? $progress->byVisa($profile, $plans) : [],
            'prep'      => $profile ? $planner->preparation($profile, $plans) : ['bars' => [], 'age' => null],
            'possible'  => $profile?->visa_code ? $rules->where('from_code', $profile->visa_code)->where('status', '!=', 'forbidden')->pluck('to_code')->values()->all() : [],
            'notices'   => VisaNoticeWatch::approved(),
            'preview'   => $preview,
            'profile'   => $profile,
            'visa'      => $profile ? $progress->countdown($profile->visa_start, $profile->visa_end) : null,
            'contract'  => $profile ? $progress->countdown($profile->contract_start, $profile->contract_end) : null,
            'timeline'  => $profile ? $progress->timeline($profile) : ['stages' => [], 'goal' => null],
            'readiness' => $profile ? $progress->readiness($profile) : [],
            'targets'   => VisaProgress::targets(),
            'types'     => VisaType::where('is_active', true)->orderBy('sort')->get(),
            'quizzes'   => VisaQuiz::where('is_active', true)->orderBy('title')->get(),
            'portfolio' => app(VisaSurvey::class)->portfolio($profile),
            'surveyed'  => isset($profile?->details['survey']['profile']),
            'form'      => $this->surveyForm($profile),
        ];
    }

    /** The profile survey, ready to open in a dialog. */
    private function surveyForm(?VisaProfile $profile): ?array
    {
        $quiz = auth()->check() ? VisaQuiz::where('slug', 'profile')->where('is_active', true)->first() : null;

        return $quiz ? ['quiz' => $quiz, 'prefill' => $this->prefill(app(VisaSurvey::class)->known($profile, $quiz), $quiz)] : null;
    }

    public function path(Request $request, PathFinder $finder)
    {
        $profile = auth()->check() ? VisaProfile::firstWhere('user_id', auth()->id()) : null;
        $types = VisaType::where('is_active', true)->orderBy('sort')->get();
        $pick = fn (string $key, ?string $default) => $types->contains('code', $v = $request->query($key, $default)) ? $v : null;
        $from = $pick('from', $profile?->visa_code);
        $to = $pick('to', $profile?->details['goal_code'] ?? null);
        // An admin can try the finder before the rules are checked.
        $preview = (bool) auth()->user()?->isAdmin();
        $rules = $preview ? VisaRule::where('is_active', true)->get() : VisaRule::visible()->get();
        $result = $from && $to ? $finder->find($rules, $from, $to, $finder->facts($profile)) : ['routes' => [], 'forbidden' => false];

        return view('visa.path', compact('types', 'from', 'to', 'result', 'preview'));
    }

    public function show(string $code)
    {
        $type = VisaType::where('code', $code)->where('is_active', true)->firstOrFail();

        return view('visa.show', [
            'type'    => $type,
            'quizzes' => VisaQuiz::where('is_active', true)->where('visa_code', $type->code)->get(),
        ]);
    }

    public function quiz(string $slug, VisaSurvey $survey)
    {
        $quiz = self::findQuiz($slug);
        $profile = auth()->check() ? VisaProfile::firstWhere('user_id', auth()->id()) : null;
        $prefill = $this->prefill($survey->known($profile, $quiz), $quiz);

        return view('visa.quiz', compact('quiz', 'prefill'));
    }

    /** @return array<int, mixed> what to put in the form, by question position */
    private function prefill(array $known, VisaQuiz $quiz): array
    {
        $prefill = [];
        foreach ($quiz->questions as $i => $q) {
            $value = $known[VisaSurvey::id($q)] ?? null;
            if ($value !== null) {
                // Months are kept as YYYY-MM; a date box needs a day.
                $value = ($q['type'] ?? '') === 'date' && strlen($value) === 7 ? "$value-01" : $value;
                $prefill[$i] = is_array($value) ? $value : (string) $value;
            }
        }

        return $prefill;
    }

    public function answer(Request $request, string $slug, VisaSurvey $survey)
    {
        $quiz = self::findQuiz($slug);
        $request->validate(['answers' => 'required|array|max:200', 'consent' => 'accepted'], ['consent.accepted' => 'सुरक्षित गर्न सहमति चाहिन्छ।', 'answers.required' => 'कम्तीमा एउटा प्रश्नको उत्तर दिनुहोस्।']);
        $survey->save($request->user()->id, $quiz, $survey->clean($quiz, $request->input('answers')));

        // The form saves without leaving the page, so a mistake never clears what was typed.
        if ($request->expectsJson()) {
            $request->session()->flash('success', 'तपाईंको उत्तर सुरक्षित भयो।');

            return response()->json(['redirect' => "/visa/test/{$slug}/result"]);
        }

        return redirect("/visa/test/{$slug}/result")->with('success', 'तपाईंको उत्तर सुरक्षित भयो।');
    }

    public function result(Request $request, string $slug, VisaSurvey $survey, VisaAdvisor $advisor, VisaProgress $progress, PathFinder $finder, VisaPlan $planner)
    {
        $quiz = self::findQuiz($slug);
        $profile = VisaProfile::firstWhere('user_id', $request->user()->id);
        $saved = $profile?->details['survey'][$slug] ?? null;
        if (!$saved) {
            return redirect("/visa/test/{$slug}");
        }

        return view('visa.result', $this->overview($profile, $progress, $finder, $planner) + ['quiz' => $quiz, 'score' => $survey->score($quiz, $saved['answers']), 'savedAt' => $saved['at'], 'canExplain' => $advisor->available()]);
    }

    public function explain(Request $request, string $slug, VisaSurvey $survey, VisaAdvisor $advisor)
    {
        $quiz = self::findQuiz($slug);
        $saved = VisaProfile::firstWhere('user_id', $request->user()->id)?->details['survey'][$slug] ?? null;
        abort_unless($saved, 404);
        try {
            return response()->json(['text' => $advisor->explain($quiz->title, $survey->score($quiz, $saved['answers']))]);
        } catch (\RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 503);
        }
    }

    /** An unfinished test can be tried by an admin before members see it. */
    public static function findQuiz(string $slug): VisaQuiz
    {
        $quiz = VisaQuiz::where('slug', $slug)->firstOrFail();
        abort_unless($quiz->is_active || auth()->user()?->isAdmin(), 404);

        return $quiz;
    }

    public function save(Request $request)
    {
        $data = $request->validate(self::rules(), [], ['visa_end' => 'भिसा अन्त्य मिति', 'contract_end' => 'करार अन्त्य मिति']);
        self::store($request->user()->id, $data);

        return redirect('/visa')->with('success', 'तपाईंको विवरण सुरक्षित भयो।');
    }

    /** Each dialog on the page saves only its own fields, so one can never wipe another's. */
    public function saveSection(Request $request, string $section)
    {
        $data = $request->validateWithBag($section, self::sectionRules($section, $request), self::messages(), self::labels());
        self::patch($request->user()->id, $section, $data);

        return redirect('/visa')->with('success', 'तपाईंको विवरण सुरक्षित भयो।');
    }

    public function destroy(Request $request)
    {
        VisaProfile::where('user_id', $request->user()->id)->delete();

        return redirect('/visa')->with('success', 'तपाईंको भिसा विवरण मेटाइयो।');
    }

    public static function rules(): array
    {
        $codes = Rule::in(VisaType::pluck('code'));
        $month = ['nullable', 'date_format:Y-m', 'after:1989-12', 'before:2100-01'];
        $date = ['nullable', 'date_format:Y-m-d', 'after:1990-01-01', 'before:2100-01-01'];

        return [
            'visa_code'        => ['nullable', $codes],
            'visa_start'       => $date,
            'visa_end'         => [...$date, 'after_or_equal:visa_start'],
            'contract_start'   => $date,
            'contract_end'     => [...$date, 'after_or_equal:contract_start'],
            'remind'           => 'nullable|boolean',
            'stages'           => 'nullable|array|max:' . self::MAX_STAGES,
            'stages.*.code'    => ['nullable', $codes],
            'stages.*.start'   => $month,
            'stages.*.end'     => $month,
            'goal_code'        => ['nullable', $codes],
            'goal_date'        => $month,
            'income'           => 'nullable|integer|min:0|max:1000000',
            'income_target'    => 'nullable|integer|min:0|max:1000000',
            'volunteer'        => 'nullable|integer|min:0|max:100000',
            'volunteer_target' => 'nullable|integer|min:0|max:100000',
            'kiip'             => 'nullable|integer|min:0|max:5',
            'topik'            => 'nullable|integer|min:0|max:6',
            'age'              => 'nullable|integer|min:15|max:100',
            'degree'           => 'nullable|integer|min:0|max:4',
            'married'          => 'nullable|boolean',
            'checks'           => 'nullable|array|max:30',
            'checks.*'         => 'string|max:150',
        ];
    }

    public static function labels(): array
    {
        return ['visa_start' => 'भिसा सुरु मिति', 'visa_end' => 'भिसा अन्त्य मिति', 'contract_start' => 'करार सुरु मिति', 'contract_end' => 'करार अन्त्य मिति',
            'entry_date' => 'कोरिया प्रवेश मिति', 'goal_date' => 'लक्ष्य महिना', 'stages.*.start' => 'सुरु महिना', 'stages.*.end' => 'अन्त्य महिना'];
    }

    public static function messages(): array
    {
        return ['date_format' => ':attribute YYYY-MM-DD जस्तै ढाँचामा लेख्नुहोस्।', 'after_or_equal' => ':attribute सुरु मितिभन्दा पछि हुनुपर्छ।'];
    }

    /** The rules for one of the three dialogs: dates, goal or readiness. */
    public static function sectionRules(string $section, Request $request): array
    {
        $all = self::rules();
        $pick = fn (array $keys) => array_intersect_key($all, array_flip($keys));
        $date = ['nullable', 'date_format:Y-m-d', 'after:1990-01-01', 'before:2100-01-01'];

        return match ($section) {
            'dates' => [
                'visa_start' => $date, 'contract_start' => $date,
                // The start dates are optional; the order is only checked when one is given.
                'visa_end' => $request->filled('visa_start') ? [...$date, 'after_or_equal:visa_start'] : $date,
                'contract_end' => $request->filled('contract_start') ? [...$date, 'after_or_equal:contract_start'] : $date,
                'mismatch' => 'nullable|boolean', 'remind' => 'nullable|boolean', 'visa_code' => $all['visa_code'],
            ],
            'goal' => ['entry_date' => $date, 'next_code' => ['nullable', Rule::in(VisaType::pluck('code'))], 'next_date' => ['nullable', 'date_format:Y-m', 'after:1989-12', 'before:2100-01'],
                    'need' => 'nullable|array', 'need.*.income' => 'nullable|integer|min:0|max:1000000', 'need.*.kiip' => 'nullable|integer|min:0|max:5',
                    'need.*.topik' => 'nullable|integer|min:0|max:6', 'need.*.years_korea' => 'nullable|integer|min:0|max:60'] + $pick(['visa_code', 'goal_code', 'goal_date', 'stages', 'stages.*.code', 'stages.*.start', 'stages.*.end']),
            'progress' => ['rows' => 'required|array|max:20', 'rows.*' => 'array',
                'rows.*.income' => 'nullable|integer|min:0|max:1000000', 'rows.*.kiip' => 'nullable|integer|min:0|max:5',
                'rows.*.topik' => 'nullable|integer|min:0|max:6', 'rows.*.assets' => 'nullable|integer|min:0|max:100000000'],
            'readiness' => ['year' => 'required|integer|min:2000|max:' . (VisaProgress::today()->year + 1),
                'assets' => 'nullable|integer|min:0|max:100000000', 'assets_target' => 'nullable|integer|min:0|max:100000000']
                + $pick(['income', 'income_target', 'volunteer', 'volunteer_target', 'kiip', 'topik', 'age', 'degree', 'married', 'checks', 'checks.*']),
        };
    }

    /** The table by visa. Only the visas and columns sent are written; an emptied box is removed. */
    private static function patchVisas(VisaProfile $profile, array $details, array $rows): array
    {
        $progress = app(VisaProgress::class);
        $profile->details = $details;
        foreach ($progress->byVisa($profile) as $visa) {
            if (!array_key_exists($visa['code'], $rows)) {
                continue;
            }
            $sent = array_intersect_key($rows[$visa['code']], array_flip(VisaProgress::GROWTH));
            $kept = array_filter(array_merge($details['visas'][$visa['code']] ?? [], $sent), fn ($v) => $v !== null && $v !== '');
            $details['visas'][$visa['code']] = array_map('intval', $kept);
            // The current visa's figures are also today's, which the readiness bars use.
            if ($visa['state'] === 'now') {
                $year = VisaProgress::today()->year;
                foreach ($sent as $key => $value) {
                    if ($value === null || $value === '') {
                        unset($details[$key], $details['years'][$year][$key]);
                    } else {
                        $details[$key] = $details['years'][$year][$key] = (int) $value;
                    }
                }
                $details['years'][$year]['visa'] ??= $visa['code'];
            }
        }
        $details['visas'] = array_filter($details['visas'] ?? []);

        return $details;
    }

    public static function patch(int $userId, string $section, array $data): VisaProfile
    {
        $profile = VisaProfile::firstOrNew(['user_id' => $userId]);
        $details = $profile->details ?? [];
        $before = [$profile->visa_end?->format('Y-m-d'), $profile->contract_end?->format('Y-m-d')];

        // Only the keys that arrived are written.
        if ($section === 'dates') {
            $profile->fill(array_intersect_key($data, array_flip(['visa_start', 'visa_end', 'contract_start', 'contract_end'])));
            if (array_key_exists('remind', $data)) {
                $profile->remind = (bool) $data['remind'];
            }
            if (array_key_exists('visa_code', $data)) {
                $profile->visa_code = $data['visa_code'];
            }
            if (array_key_exists('mismatch', $data)) {
                $details['mismatch'] = (bool) $data['mismatch'];
            }
        } elseif ($section === 'goal') {
            if (array_key_exists('visa_code', $data)) {
                $profile->visa_code = $data['visa_code'];
            }
            if (array_key_exists('stages', $data)) {
                $details['stages'] = self::stages($data['stages'] ?? []);
            }
            $details = array_merge($details, array_intersect_key($data, array_flip(['goal_code', 'goal_date', 'entry_date', 'next_code', 'next_date'])));
            if (array_key_exists('need', $data)) {
                $details['need'] = collect(['next', 'goal'])->mapWithKeys(fn ($k) => [$k => array_map('intval', array_filter($data['need'][$k] ?? [], fn ($x) => $x !== null && $x !== ''))])->all();
            }
        } elseif ($section === 'progress') {
            $details = self::patchVisas($profile, $details, $data['rows']);
        } else {
            $year = (int) $data['year'];
            unset($data['year']);
            $measures = array_intersect_key($data, array_flip(['income', 'kiip', 'topik', 'assets', 'degree']));
            $details['years'][$year] = array_merge($details['years'][$year] ?? ['visa' => $profile->visa_code], $measures);
            krsort($details['years']);
            $details['years'] = array_slice($details['years'], 0, 15, true);
            // An older year only adds to the chart; today's values drive the progress bars.
            if ($year >= VisaProgress::today()->year) {
                $details = array_merge($details, $data);
                if (array_key_exists('checks', $data) === false) {
                    $details['checks'] = [];
                }
            }
        }

        $profile->details = $details;
        if ($before !== [$profile->visa_end?->format('Y-m-d'), $profile->contract_end?->format('Y-m-d')]) {
            $profile->reminded = null;
        }
        $profile->save();

        return $profile;
    }

    private static function stages(array $stages): array
    {
        return collect($stages)->filter(fn ($s) => !empty($s['code']) && !empty($s['start']))
            ->map(fn ($s) => ['code' => $s['code'], 'start' => $s['start'], 'end' => !empty($s['end']) && $s['end'] >= $s['start'] ? $s['end'] : null])
            ->sortBy('start')->values()->all();
    }

    public static function store(int $userId, array $data): VisaProfile
    {
        $stages = self::stages($data['stages'] ?? []);
        $details = ['stages' => $stages];
        foreach (['goal_code', 'goal_date', 'income', 'income_target', 'volunteer', 'volunteer_target', 'kiip', 'topik', 'age', 'degree', 'married', 'checks'] as $key) {
            $details[$key] = $data[$key] ?? null;
        }

        $profile = VisaProfile::firstOrNew(['user_id' => $userId]);
        // Keep what this form does not carry: yearly records, assets, entry date, mismatch tick.
        $details = array_merge($profile->details ?? [], $details);
        $changed = $profile->visa_end?->format('Y-m-d') !== ($data['visa_end'] ?? null) || $profile->contract_end?->format('Y-m-d') !== ($data['contract_end'] ?? null);
        $profile->fill([
            'visa_code' => $data['visa_code'] ?? null,
            'visa_start' => $data['visa_start'] ?? null, 'visa_end' => $data['visa_end'] ?? null,
            'contract_start' => $data['contract_start'] ?? null, 'contract_end' => $data['contract_end'] ?? null,
            'details' => $details, 'remind' => (bool) ($data['remind'] ?? false),
        ]);
        if ($changed) {
            $profile->reminded = null; // new dates get new reminders
        }
        $profile->save();

        return $profile;
    }
}
