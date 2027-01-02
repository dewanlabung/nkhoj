<?php

namespace App\Http\Controllers\Api\V1;

use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Models\QnA\Answer;
use App\Models\QnA\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class QuestionController extends ContentController
{
    public function index(Request $request)
    {
        $query = $this->visible()->with('user:id,name')->latest('id');
        if ($s = $request->query('q')) {
            $query->where('title', 'like', "%{$s}%");
        }

        return $this->paged($query, fn (Question $q) => $this->shape($q));
    }

    public function show(string $slug)
    {
        $question = $this->visible()->where('slug', $slug)
            ->with(['user:id,name', 'answers' => fn ($q) => $q->visible()->with('user:id,name')])
            ->firstOrFail();
        $question->increment('views_count');

        return $this->one($this->shape($question) + [
            'answers' => $question->answers->sortByDesc('is_best')->values()->map(fn (Answer $a) => [
                'id' => $a->id, 'content' => $a->content, 'is_best' => (bool) $a->is_best,
                'author' => $a->is_anonymous ? null : $a->user?->name,
                'created_at' => $a->created_at,
            ]),
            'custom_fields' => $this->customFieldsFor($question, false),
        ]);
    }

    public function mine(Request $request)
    {
        return $this->paged(Question::where('user_id', $request->user()->id)->latest('id'), fn (Question $q) => $this->shape($q));
    }

    public function mineShow(int $id)
    {
        $question = Question::findOrFail($id);
        $this->own($question);

        return $this->one($question->toArray() + ['custom_fields' => $this->customFieldsFor($question, true)]);
    }

    public function store(Request $request)
    {
        $data = $this->check($request, true);
        $user = $request->user();

        $customFieldInput = $request->input('custom_fields', []);
        $errors = CustomFieldValues::validationErrors('question', $customFieldInput);
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $question = DB::transaction(function () use ($data, $user, $customFieldInput) {
            $question = Question::create($data + [
                'user_id' => $user->id,
                'slug'    => $this->slug('questions', $data['title'], 'question'),
                'status'  => \App\Services\PostApproval::holdsNew($user) ? 'pending' : 'open',
            ]);
            CustomFieldValues::apply($question, 'question', $customFieldInput);

            return $question;
        });
        DB::table('question_follows')->insertOrIgnore(['question_id' => $question->id, 'user_id' => $user->id, 'created_at' => now()]);
        $user->increment('reputation', 2);

        return $this->one($question->only('id', 'slug'), 201);
    }

    public function update(Request $request, int $id)
    {
        $question = Question::findOrFail($id);
        $this->own($question);
        $data = $this->check($request, false);

        DB::table('question_revisions')->insert([
            'question_id' => $question->id, 'user_id' => $request->user()->id,
            'title' => $question->title, 'content' => $question->content,
            'created_at' => now(),
        ]);
        $question->update($data + ['edited_at' => now()]);

        if ($request->has('custom_fields')) {
            CustomFieldValues::save($question, 'question', $request->input('custom_fields', []));
        }

        return $this->one($question->only('id', 'slug'));
    }

    public function destroy(int $id)
    {
        $question = Question::findOrFail($id);
        $this->own($question);
        $question->delete();

        return $this->done();
    }

    public function answer(Request $request, int $id)
    {
        $question = $this->visible()->findOrFail($id);
        abort_if($question->status === 'closed', 422, 'This question is closed.');
        $data = $request->validate(['content' => 'required|string|min:10|max:20000', 'is_anonymous' => 'nullable|boolean']);

        $answer = Answer::create([
            'question_id' => $question->id, 'user_id' => $request->user()->id,
            'content' => $data['content'], 'is_anonymous' => $request->boolean('is_anonymous'),
        ]);
        $question->increment('answers_count');
        $request->user()->increment('reputation', 1);

        return $this->one(['id' => $answer->id, 'slug' => $question->slug], 201);
    }

    public function updateAnswer(Request $request, int $id)
    {
        $answer = Answer::findOrFail($id);
        $this->own($answer);
        $answer->update($request->validate(['content' => 'required|string|min:10|max:20000']));

        return $this->one(['id' => $answer->id]);
    }

    public function destroyAnswer(int $id)
    {
        $answer = Answer::findOrFail($id);
        $this->own($answer);
        $question = Question::find($answer->question_id);
        $answer->delete();

        if ($question) {
            $question->update([
                'answers_count'  => Answer::where('question_id', $question->id)->count(),
                'best_answer_id' => $question->best_answer_id == $id ? null : $question->best_answer_id,
            ]);
        }

        return $this->done();
    }

    private function visible()
    {
        return Question::where('status', '!=', 'pending')->where('is_private', false)->visibleTo(auth()->user());
    }

    private function shape(Question $q): array
    {
        return [
            'id' => $q->id, 'slug' => $q->slug, 'title' => $q->title, 'content' => $q->content,
            'author' => $q->is_anonymous ? null : $q->user?->name,
            'answers_count' => (int) $q->answers_count, 'created_at' => $q->created_at,
        ];
    }

    /**
     * $editable true returns every active field with its definition, for an edit screen;
     * false returns only the ones marked "Show on Profile" that have a value, for display.
     */
    private function customFieldsFor(Question $question, bool $editable): array
    {
        if (!$editable) {
            return CustomFieldValues::forDisplay($question, 'question')
                ->map(fn (CustomField $f) => ['id' => $f->id, 'label' => $f->label, 'value' => $f->value])
                ->all();
        }

        $saved = $question->customFieldValueMap();

        return CustomField::activeFor('question')->map(fn (CustomField $f) => [
            'id' => $f->id, 'label' => $f->label, 'type' => $f->type, 'options' => $f->optionList(),
            'is_mandatory' => $f->is_mandatory, 'value' => $saved[$f->id] ?? null,
        ])->all();
    }

    private function check(Request $request, bool $new): array
    {
        $data = $request->validate([
            'title'        => ($new ? '' : 'sometimes|') . 'required|string|min:5|max:300',
            'content'      => 'nullable|string|max:20000',
            'category_id'  => 'nullable|exists:categories,id',
            'is_anonymous' => 'nullable|boolean',
        ]);
        if (array_key_exists('is_anonymous', $data)) {
            $data['is_anonymous'] = $request->boolean('is_anonymous');
        }

        return $data;
    }
}
