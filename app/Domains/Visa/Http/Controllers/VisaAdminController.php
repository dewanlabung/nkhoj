<?php

namespace App\Domains\Visa\Http\Controllers;

use App\Domains\Admin\Http\Controllers\BaseAdminController;
use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\VisaProgress;
use App\Services\SiteSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class VisaAdminController extends BaseAdminController
{
    public function index()
    {
        $this->requireAdmin();

        return view('admin.visa.index', [
            'types'   => VisaType::orderBy('sort')->get(),
            'quizzes' => VisaQuiz::orderBy('title')->get(),
            'targets' => VisaProgress::targets(),
            // Counts only: the admin never sees one member's dates.
            'members' => VisaProfile::count(),
            'byVisa'  => VisaProfile::selectRaw('visa_code, COUNT(*) as n')->whereNotNull('visa_code')->groupBy('visa_code')->orderByDesc('n')->pluck('n', 'visa_code'),
        ]);
    }

    public function editType(?int $id = null)
    {
        $this->requireAdmin();

        return view('admin.visa.type', ['type' => $id ? VisaType::findOrFail($id) : new VisaType(['is_active' => true, 'group' => 'other'])]);
    }

    public function saveType(Request $request, ?int $id = null)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'code'         => ['required', 'string', 'max:12', 'regex:/^[A-Z]-[0-9A-Z-]+$/', Rule::unique('visa_types', 'code')->ignore($id)],
            'name_ko'      => 'required|string|max:60',
            'name_ne'      => 'required|string|max:100',
            'group'        => ['required', Rule::in(array_keys(VisaType::GROUPS))],
            'summary'      => 'nullable|string|max:2000',
            'requirements' => 'nullable|string|max:5000',
            'documents'    => 'nullable|string|max:5000',
            'changes'      => 'nullable|string|max:5000',
            'source_url'   => 'nullable|url:http,https|max:500',
            'checked_on'   => 'nullable|date|before_or_equal:tomorrow',
            'sort'         => 'nullable|integer|min:0|max:65000',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['sort'] = $data['sort'] ?? 0;
        $type = $id ? VisaType::findOrFail($id) : new VisaType();
        $type->fill($data)->save();

        return redirect('/admin/visa')->with('success', "{$type->code} saved.");
    }

    public function editQuiz(?int $id = null)
    {
        $this->requireAdmin();

        return view('admin.visa.quiz', [
            'quiz'  => $id ? VisaQuiz::findOrFail($id) : new VisaQuiz(['questions' => [], 'pass_score' => 0]),
            'codes' => VisaType::orderBy('sort')->pluck('code'),
        ]);
    }

    public function saveQuiz(Request $request, ?int $id = null)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'title'          => 'required|string|max:150',
            'slug'           => ['nullable', 'alpha_dash:ascii', 'max:60', Rule::unique('visa_quizzes', 'slug')->ignore($id)],
            'visa_code'      => ['nullable', Rule::in(VisaType::pluck('code'))],
            'intro'          => 'nullable|string|max:1000',
            'pass_score'     => 'required|integer|min:0|max:60000',
            'questions_text' => 'required|string|max:20000',
            'source_url'     => 'nullable|url:http,https|max:500',
            'checked_on'     => 'nullable|date|before_or_equal:tomorrow',
        ]);
        $questions = VisaQuiz::parse($data['questions_text']);
        if (!$questions) {
            throw ValidationException::withMessages(['questions_text' => 'Check the format below: one blank line between questions, and every choice as "- label | points".']);
        }

        $quiz = $id ? VisaQuiz::findOrFail($id) : new VisaQuiz();
        unset($data['questions_text']);
        $data['slug'] = $data['slug'] ?: ($quiz->slug ?: (Str::slug($data['title']) ?: 'test') . '-' . Str::lower(Str::random(4)));
        $quiz->fill($data + ['questions' => $questions, 'is_active' => $request->boolean('is_active')])->save();

        return redirect('/admin/visa')->with('success', 'Test saved.');
    }

    public function deleteQuiz(int $id)
    {
        $this->requireAdmin();
        VisaQuiz::findOrFail($id)->delete();

        return redirect('/admin/visa')->with('success', 'Test deleted.');
    }

    public function insights(\App\Domains\Visa\Services\VisaSurvey $survey)
    {
        $this->requireAdmin();

        return view('admin.visa.insights', ['insights' => $survey->insights()]);
    }

    public function saveTargets(Request $request, SiteSettingsService $settings)
    {
        $this->requireAdmin();
        $data = $request->validate([
            'income' => 'required|integer|min:0|max:1000000', 'volunteer' => 'required|integer|min:0|max:100000',
            'kiip' => 'required|integer|min:0|max:5', 'checklist' => 'nullable|string|max:3000', 'routes' => 'nullable|string|max:3000', 'terms' => 'nullable|string|max:20000', 'watch_words' => 'nullable|string|max:5000',
            'gni' => 'nullable|integer|min:0|max:1000000', 'assets' => 'nullable|integer|min:0|max:100000000', 'mismatch_days' => 'nullable|integer|min:0|max:3650',
        ]);
        $data['checklist'] = array_slice(array_values(array_unique(array_filter(array_map('trim', preg_split('/\R/u', (string) ($data['checklist'] ?? '')))))), 0, 30);
        $routes = isset($data['routes']) ? array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['routes'])))), 0, 20) : null;
        $extra = array_map('intval', array_filter($request->only('gni', 'assets', 'mismatch_days'), fn ($v) => $v !== null));
        if ($request->filled('terms')) {
            $extra['terms'] = array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['terms'])))), 0, 300);
        }
        if ($request->filled('watch_words')) {
            $extra['watch_words'] = array_slice(array_values(array_filter(array_map('trim', preg_split('/\R/u', $data['watch_words'])))), 0, 100);
        }
        $settings->merge(['visa' => ['income' => (int) $data['income'], 'volunteer' => (int) $data['volunteer'], 'kiip' => (int) $data['kiip'], 'checklist' => $data['checklist']]
            + ($request->has('routes') ? ['routes' => $routes ?? []] : [])
            + $extra + VisaProgress::targets()]);

        return redirect('/admin/visa')->with('success', 'Goal targets saved.');
    }
}
