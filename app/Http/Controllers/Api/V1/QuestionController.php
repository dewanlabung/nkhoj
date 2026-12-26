<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\QnA\Answer;
use App\Models\QnA\Question;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuestionController extends Controller
{
    public function index()
    {
        $page = $this->visible()->with('user:id,name,username')->latest()->paginate(20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($q) => $this->summary($q)),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage()],
        ]);
    }

    public function show(string $slug)
    {
        $question = $this->visible()
            ->with(['user:id,name,username', 'answers.user:id,name,username'])
            ->where('slug', $slug)
            ->firstOrFail();

        $question->increment('views_count');

        return response()->json(['data' => $this->summary($question) + [
            'answers' => $question->answers->map(fn ($a) => [
                'id'      => $a->id,
                'content' => $a->content,
                'author'  => $a->is_anonymous ? null : $a->user?->name,
                'is_best' => $a->is_best,
            ])->sortByDesc('is_best')->values(),
        ]]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'title'        => 'required|string|min:5|max:300',
            'content'      => 'nullable|string|max:10000',
            'is_anonymous' => 'boolean',
        ]);

        $base = Str::slug($data['title']) ?: 'question';
        for ($slug = $base, $i = 1; Question::withTrashed()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        $question = Question::create([
            'user_id'      => $request->user()->id,
            'title'        => $data['title'],
            'slug'         => $slug,
            'content'      => $data['content'] ?? null,
            'is_anonymous' => $request->boolean('is_anonymous'),
            'status'       => 'open',
        ]);

        DB::table('question_follows')->insertOrIgnore([
            'question_id' => $question->id,
            'user_id'     => $request->user()->id,
            'created_at'  => now(),
        ]);
        $request->user()->increment('reputation', 2);

        return response()->json(['data' => ['id' => $question->id, 'slug' => $question->slug]], 201);
    }

    public function answer(Request $request, int $id)
    {
        $data = $request->validate([
            'content'      => 'required|string|min:10|max:10000',
            'is_anonymous' => 'boolean',
        ]);

        $question = $this->visible()->findOrFail($id);
        abort_if($question->status === 'closed', 403, 'This question is closed');

        $answer = Answer::create([
            'question_id'  => $question->id,
            'user_id'      => $request->user()->id,
            'content'      => $data['content'],
            'is_anonymous' => $request->boolean('is_anonymous'),
        ]);
        $question->increment('answers_count');
        $request->user()->increment('reputation', 1);

        return response()->json(['data' => ['id' => $answer->id]], 201);
    }

    /** Pending and private questions never leave through the app API. */
    private function visible()
    {
        return Question::where('status', '!=', 'pending')->where('is_private', false);
    }

    private function summary(Question $q): array
    {
        return [
            'id'            => $q->id,
            'slug'          => $q->slug,
            'title'         => $q->title,
            'content'       => $q->content,
            'author'        => $q->is_anonymous ? null : $q->user?->name,
            'answers_count' => $q->answers_count ?? 0,
            'created_at'    => $q->created_at?->toIso8601String(),
        ];
    }
}
