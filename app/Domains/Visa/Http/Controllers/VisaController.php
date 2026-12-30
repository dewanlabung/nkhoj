<?php

namespace App\Domains\Visa\Http\Controllers;

use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaRule;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\PathFinder;
use App\Domains\Visa\Services\VisaProgress;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class VisaController extends Controller
{
    public const MAX_STAGES = 6;

    public function index(VisaProgress $progress)
    {
        $profile = auth()->check() ? VisaProfile::firstWhere('user_id', auth()->id()) : null;

        return view('visa.index', [
            'profile'   => $profile,
            'visa'      => $profile ? $progress->countdown($profile->visa_start, $profile->visa_end) : null,
            'contract'  => $profile ? $progress->countdown($profile->contract_start, $profile->contract_end) : null,
            'timeline'  => $profile ? $progress->timeline($profile) : ['stages' => [], 'goal' => null],
            'readiness' => $profile ? $progress->readiness($profile) : [],
            'targets'   => VisaProgress::targets(),
            'types'     => VisaType::where('is_active', true)->orderBy('sort')->get(),
            'quizzes'   => VisaQuiz::where('is_active', true)->orderBy('title')->get(),
        ]);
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

    public function quiz(string $slug)
    {
        $quiz = VisaQuiz::where('slug', $slug)->firstOrFail();
        // An unfinished test can be tried by an admin before members see it.
        abort_unless($quiz->is_active || auth()->user()?->isAdmin(), 404);

        return view('visa.quiz', compact('quiz'));
    }

    public function save(Request $request)
    {
        $data = $request->validate(self::rules(), [], ['visa_end' => 'भिसा अन्त्य मिति', 'contract_end' => 'करार अन्त्य मिति']);
        self::store($request->user()->id, $data);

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

    public static function store(int $userId, array $data): VisaProfile
    {
        $stages = collect($data['stages'] ?? [])->filter(fn ($s) => !empty($s['code']) && !empty($s['start']))
            ->map(fn ($s) => ['code' => $s['code'], 'start' => $s['start'], 'end' => !empty($s['end']) && $s['end'] >= $s['start'] ? $s['end'] : null])
            ->sortBy('start')->values()->all();
        $details = ['stages' => $stages];
        foreach (['goal_code', 'goal_date', 'income', 'income_target', 'volunteer', 'volunteer_target', 'kiip', 'topik', 'age', 'degree', 'married', 'checks'] as $key) {
            $details[$key] = $data[$key] ?? null;
        }

        $profile = VisaProfile::firstOrNew(['user_id' => $userId]);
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
