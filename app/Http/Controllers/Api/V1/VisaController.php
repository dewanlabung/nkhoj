<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Visa\Http\Controllers\VisaController as Web;
use App\Domains\Visa\Models\VisaProfile;
use App\Domains\Visa\Models\VisaQuiz;
use App\Domains\Visa\Models\VisaRule;
use App\Domains\Visa\Models\VisaType;
use App\Domains\Visa\Services\VisaProgress;
use Illuminate\Http\Request;

/** The visa center for the apps. A member only ever reaches their own dates. */
class VisaController extends ContentController
{
    public function types()
    {
        return $this->one(VisaType::where('is_active', true)->orderBy('sort')->get()->toArray());
    }

    /** Only rules a person has checked. */
    public function rules()
    {
        return $this->one(VisaRule::visible()->orderBy('from_code')->get()->toArray());
    }

    public function quizzes()
    {
        return $this->one(VisaQuiz::where('is_active', true)->orderBy('title')->get()->toArray());
    }

    public function show(Request $request, VisaProgress $progress)
    {
        return $this->mine(VisaProfile::firstWhere('user_id', $request->user()->id), $progress);
    }

    public function save(Request $request, VisaProgress $progress)
    {
        return $this->mine(Web::store($request->user()->id, $request->validate(Web::rules())), $progress);
    }

    public function saveSection(Request $request, VisaProgress $progress, string $section)
    {
        return $this->mine(Web::patch($request->user()->id, $section, $request->validate(Web::sectionRules($section, $request))), $progress);
    }

    /** The app sends answers keyed by question position, as in /visa/tests. */
    public function answer(Request $request, string $slug, \App\Domains\Visa\Services\VisaSurvey $survey)
    {
        $quiz = \App\Domains\Visa\Models\VisaQuiz::where('slug', $slug)->where('is_active', true)->firstOrFail();
        $request->validate(['answers' => 'required|array|max:200', 'consent' => 'accepted']);
        $answers = $survey->clean($quiz, $request->input('answers'));
        $survey->save($request->user()->id, $quiz, $answers);

        return response()->json(['data' => $survey->score($quiz, $answers)]);
    }

    public function destroy(Request $request)
    {
        VisaProfile::where('user_id', $request->user()->id)->delete();

        return $this->done();
    }

    private function mine(?VisaProfile $profile, VisaProgress $progress)
    {
        return $this->one($profile ? [
            'profile'   => $profile->toArray(),
            'visa'      => $progress->countdown($profile->visa_start, $profile->visa_end),
            'contract'  => $progress->countdown($profile->contract_start, $profile->contract_end),
            'timeline'  => $progress->timeline($profile),
            'readiness' => $progress->readiness($profile),
            'mismatch'  => $progress->mismatch($profile),
            'years'     => $progress->years($profile),
            'by_visa'   => $progress->byVisa($profile),
            'portfolio' => app(\App\Domains\Visa\Services\VisaSurvey::class)->portfolio($profile),
        ] : ['profile' => null]);
    }
}
