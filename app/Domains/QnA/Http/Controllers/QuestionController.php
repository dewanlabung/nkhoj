<?php

namespace App\Domains\QnA\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Traits\SavesOptimizedThumbnail;
use Illuminate\Http\Request;
use App\Models\QnA\Question;
use App\Models\QnA\Answer;
use App\Models\QnA\AnswerComment;
use App\Models\QnA\QuestionFlag;
use App\Models\QnA\QuestionRevision;
use App\Models\QnA\AnswerRevision;
use App\Models\Blog\Category;
use App\Models\Blog\Tag;
use App\Models\UserEngagement\User;
use App\Models\Blog\Bookmark;
use App\Domains\Admin\Models\CustomField;
use App\Domains\Admin\Services\CustomFieldValues;
use App\Models\Core\Widget;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Services\SpamGuard\SpamGuardService;
use App\Services\SiteSettingsService;

class QuestionController extends Controller
{
    use SavesOptimizedThumbnail;

    public function __construct(private SpamGuardService $spamGuard, private SiteSettingsService $settings)
    {
    }

    /** Tabs shown on /questions, in their default order. Admin-configurable via /admin/questions-layout. */
    public static function getDefaultTabs(): array
    {
        return [
            ['key' => 'following',   'label' => 'Following',   'enabled' => true],
            ['key' => 'new',         'label' => 'Newest',       'enabled' => true],
            ['key' => 'top',         'label' => 'Top',          'enabled' => true],
            ['key' => 'trending',    'label' => 'Trending',     'enabled' => true],
            ['key' => 'hot',         'label' => 'Hot 🔥',       'enabled' => true],
            ['key' => 'must-read',   'label' => 'Must Read',    'enabled' => true],
            ['key' => 'unanswered',  'label' => 'Unanswered',   'enabled' => true],
        ];
    }

    private function sidebarData(): array
    {
        return [
            'totalQuestions'   => Question::where('status', '!=', 'pending')->count(),
            'totalAnswers'     => Answer::count(),
            'bestAnswers'      => Answer::where('is_best', true)->count(),
            'totalUsers'       => User::count(),
            'popularQuestions' => Question::where('status', 'open')
                ->visibleTo(auth()->user())
                ->withCount('answers')
                ->orderByDesc('views_count')
                ->limit(5)
                ->get(),
            'recentAnswered'   => Question::where('status', 'open')
                ->visibleTo(auth()->user())
                ->where('answers_count', '>', 0)
                ->orderByDesc('updated_at')
                ->limit(5)
                ->get(),
            'topMembers'       => User::withCount(['questions', 'answers'])
                ->orderByDesc('questions_count')
                ->limit(5)
                ->get(),
            'questionCategories' => Category::withCount(['questions' => fn($q) => $q->where('status', 'open')])
                ->having('questions_count', '>', 0)
                ->where('is_active', true)
                ->orderByDesc('questions_count')
                ->limit(10)
                ->get(),
            'popularTags' => Tag::withCount('questions')
                ->having('questions_count', '>', 0)
                ->orderByDesc('questions_count')
                ->limit(20)
                ->get(),
        ];
    }

    /**
     * Live "questions like this already exist" lookup for the ask-question form, so an asker
     * sees likely duplicates before posting instead of a moderator finding them after the fact.
     */
    public function similar(Request $request)
    {
        $q = trim((string) $request->get('q', ''));
        if (mb_strlen($q) < 5) {
            return response()->json([]);
        }

        $results = Question::select('title', 'slug', 'votes', 'answers_count')
            ->selectRaw('MATCH(title) AGAINST (? IN NATURAL LANGUAGE MODE) as relevance', [$q])
            ->where('status', '!=', 'pending')
            ->visibleTo(auth()->user())
            ->whereRaw('MATCH(title) AGAINST(? IN NATURAL LANGUAGE MODE)', [$q])
            ->orderByDesc('relevance')
            ->limit(5)
            ->get();

        return response()->json($results);
    }

    public function index(Request $request)
    {
        $layout  = $this->settings->get();
        $tabs    = $layout['question_tabs'] ?? self::getDefaultTabs();
        $savedKeys = array_column($tabs, 'key');
        foreach (self::getDefaultTabs() as $default) {
            if (!in_array($default['key'], $savedKeys)) $tabs[] = $default;
        }
        $tabs = array_values(array_filter($tabs, fn($t) => $t['enabled'] && ($t['key'] !== 'following' || auth()->check())));

        $defaultTab = $layout['question_default_tab'] ?? 'new';
        $perPage    = (int) ($layout['question_per_page'] ?? 15);

        $tab    = $request->get('tab', $defaultTab);
        $search = $request->get('q', '');
        $tags   = array_filter((array) $request->get('tag', []));
        $window = $request->get('window', 'all'); // today | week | month | all — only used by top/trending

        $since = match ($window) {
            'today' => now()->subDay(),
            'week'  => now()->subWeek(),
            'month' => now()->subMonth(),
            default => null,
        };

        $query = Question::with(['user', 'category', 'tags'])
            ->withCount('answers')
            ->select('questions.*')
            ->where('status', '!=', 'pending')
            ->visibleTo(auth()->user());

        if ($request->category) {
            $cat = Category::where('slug', $request->category)->first();
            if ($cat) $query->where('category_id', $cat->id);
        }

        $samaj = null;
        if ($request->filled('samaj')) {
            $samaj = \App\Domains\Samaj\Models\Samaj::where('slug', $request->samaj)->first();
            if ($samaj) $query->where('samaj_id', $samaj->id);
        }

        // Quora-style personalized feed: only questions filed under a Topic this user follows.
        if ($tab === 'following') {
            $followedTopicIds = auth()->id()
                ? DB::table('topic_follows')->where('user_id', auth()->id())->pluck('category_id')
                : collect();
            $query->whereIn('category_id', $followedTopicIds);
        }

        if ($tags) {
            $tagIds = Tag::whereIn('slug', $tags)->pluck('id');
            $query->whereHas('tags', fn($q) => $q->whereIn('tags.id', $tagIds));
        } elseif ($request->tag) {
            // single tag string
            $tag = Tag::where('slug', $request->tag)->first();
            if ($tag) $query->whereHas('tags', fn($q) => $q->where('tags.id', $tag->id));
        }

        if ($search) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('content', 'like', "%{$search}%")
                  ->orWhereHas('answers', fn($a) => $a->where('content', 'like', "%{$search}%"));
            });
        }

        if ($tab === 'unanswered') {
            $query->where('answers_count', 0);
        }

        // Windowed trending/top count distinct viewers / net votes within the chosen window,
        // computed as a correlated subquery so pagination stays a LIMIT/OFFSET query instead of
        // loading every matching row into PHP (same reasoning as the "hot" gravity-decay fix below).
        if ($since && $tab === 'trending') {
            $query->selectSub(
                DB::table('content_views')->selectRaw('COUNT(*)')
                    ->whereColumn('viewable_id', 'questions.id')
                    ->where('viewable_type', 'question')
                    ->where('created_at', '>=', $since),
                'windowed_views'
            );
        }
        if ($since && $tab === 'top') {
            $query->selectSub(
                DB::table('question_votes')->selectRaw('COALESCE(SUM(vote), 0)')
                    ->whereColumn('question_id', 'questions.id')
                    ->where('created_at', '>=', $since),
                'windowed_votes'
            );
        }

        $questions = match($tab) {
            'trending'   => $query->orderByDesc($since ? 'windowed_views' : 'views_count')->paginate($perPage),
            'must-read'  => $query->where('answers_count', '>', 0)->orderByDesc('answers_count')->paginate($perPage),
            'top'        => $query->orderByDesc($since ? 'windowed_votes' : 'votes')->paginate($perPage),
            'unanswered' => $query->latest()->paginate($perPage),
            // Hacker-News-style gravity decay, computed in SQL so pagination stays a LIMIT/OFFSET
            // query instead of loading every matching row into PHP to sort and slice by hand.
            'hot'        => $query->orderByRaw(
                                'votes / POW(GREATEST(TIMESTAMPDIFF(HOUR, created_at, NOW()), 1) + 2, 1.5) DESC'
                            )->paginate($perPage),
            default      => $query->latest()->paginate($perPage),
        };

        return view('questions.index', array_merge(compact('questions', 'tab', 'search', 'window', 'tabs', 'samaj'), $this->sidebarData()));
    }

    public function show(\Illuminate\Http\Request $request, string $slug)
    {
        $question = Question::with([
                'user', 'category', 'tags', 'bestAnswer',
                'answers' => fn ($q) => $q->visible()->with(['user', 'comments.user']),
            ])
            ->where('slug', $slug)
            ->where('status', '!=', 'pending')
            ->firstOrFail();

        abort_unless($question->isVisibleTo(auth()->user()), 404);

        if (\App\Services\ContentViews::record('question', $question->id, $request)) {
            $question->increment('views_count');
        }

        // Related by shared tags, fall back to same category
        $tagIds = $question->tags->pluck('id');
        if ($tagIds->count()) {
            $relatedQuestions = Question::whereHas('tags', fn($q) => $q->whereIn('tags.id', $tagIds))
                ->where('id', '!=', $question->id)
                ->where('status', 'open')
                ->visibleTo(auth()->user())
                ->withCount('answers')
                ->orderByDesc('votes')
                ->limit(5)
                ->get();
        } else {
            $relatedQuestions = Question::where('category_id', $question->category_id)
                ->where('id', '!=', $question->id)
                ->where('status', 'open')
                ->visibleTo(auth()->user())
                ->withCount('answers')
                ->latest()
                ->limit(5)
                ->get();
        }

        $userId = auth()->id();

        // Vote states
        $userQuestionVote = null;
        $userAnswerVotes  = [];
        if ($userId) {
            $userQuestionVote = DB::table('question_votes')
                ->where('question_id', $question->id)->where('user_id', $userId)->value('vote');
            $userAnswerVotes = DB::table('answer_votes')
                ->whereIn('answer_id', $question->answers->pluck('id'))
                ->where('user_id', $userId)
                ->pluck('vote', 'answer_id')->toArray();
        }

        // Follow state (bookmark/flag state is now resolved by <x-post-menu> itself)
        $isFollowing = $userId && DB::table('question_follows')
            ->where('question_id', $question->id)->where('user_id', $userId)->exists();
        $canClose = $userId && in_array(auth()->user()->role ?? null, ['admin', 'editor']) && $question->status !== 'closed';

        $customFields = CustomFieldValues::forDisplay($question, 'question');

        $sidebarWidgets = Widget::forPosition('sidebar')->merge(Widget::forPosition('question_sidebar'));
        $widgetData = Widget::dataFor($sidebarWidgets);

        return view('questions.show', array_merge(
            compact('question', 'relatedQuestions', 'userQuestionVote', 'userAnswerVotes',
                    'isFollowing', 'canClose', 'customFields', 'sidebarWidgets', 'widgetData'),
            $this->sidebarData()
        ));
    }

    public function create(Request $request)
    {
        $categories = Category::where('is_active', true)->orderBy('sort_order')->get();
        $tags       = Tag::orderBy('name_en')->get();
        $customFields = CustomField::activeFor('question')->where('show_in_registration', true)->values();

        $samaj = null;
        if ($request->filled('samaj')) {
            $samaj = \App\Domains\Samaj\Models\Samaj::where('slug', $request->samaj)->first();
            if ($samaj && (!$samaj->module_qna || !$samaj->canPost(auth()->user()))) {
                $samaj = null;
            }
        }

        return view('questions.ask', array_merge(compact('categories', 'tags', 'customFields', 'samaj'), $this->sidebarData()));
    }

    public function store(Request $request)
    {
        $request->validate([
            'title'       => 'required|string|min:5|max:300',
            'content'     => 'nullable|string',
            'category_id' => 'nullable|exists:categories,id',
            'tags'        => 'nullable|string',
            'samaj_id'    => 'nullable|exists:samajs,id',
            'agree'       => 'accepted',
        ]);

        if (!auth()->check()) {
            return redirect()->route('login')->with('error', 'Please login to ask a question.');
        }

        // A samaj_id is only honored when the Samaj actually allows Q&A and the asker is an
        // approved member — never trust the hidden field alone.
        $samaj = null;
        if ($request->filled('samaj_id')) {
            $samaj = \App\Domains\Samaj\Models\Samaj::find($request->samaj_id);
            abort_if($samaj && (!$samaj->module_qna || !$samaj->canPost(auth()->user())), 403, 'You must be an approved member to ask a question in this Samaj.');
        }

        // Custom fields are checked before the question is created, so a bad value never
        // leaves a half-created question behind.
        $customFieldInput = $request->input('custom_fields', []);
        $customFieldErrors = CustomFieldValues::validationErrors('question', $customFieldInput);
        if ($customFieldErrors) {
            throw ValidationException::withMessages($customFieldErrors);
        }

        $slug = Str::slug($request->title);
        $base = $slug; $i = 1;
        while (Question::where('slug', $slug)->exists()) {
            $slug = "{$base}-{$i}"; $i++;
        }

        $imagePath = null;
        if ($request->hasFile('featured_image')) {
            $imagePath = $this->saveOptimizedThumbnail($request->file('featured_image'), 'questions');
        }

        $question = DB::transaction(function () use ($request, $slug, $imagePath, $customFieldInput, $samaj) {
            $question = Question::create([
                'user_id'        => auth()->id(),
                'samaj_id'       => $samaj?->id,
                'title'          => $request->title,
                'slug'           => $slug,
                'content'        => $request->content,
                'category_id'    => $request->category_id ?: null,
                'featured_image' => $imagePath,
                'is_poll'        => $request->boolean('is_poll'),
                'is_anonymous'   => $request->boolean('is_anonymous'),
                'is_private'     => $request->boolean('is_private'),
                'notify_email'   => $request->boolean('notify_email', true),
                'status'         => \App\Services\PostApproval::holdsNew(auth()->user()) ? 'pending' : 'open',
            ]);

            CustomFieldValues::apply($question, 'question', $customFieldInput);

            return $question;
        });

        if ($request->tags) {
            $tagNames = array_filter(array_map('trim', explode(',', $request->tags)));
            $tagIds   = [];
            foreach ($tagNames as $name) {
                $tag      = Tag::firstOrCreate(['slug' => Str::slug($name)], ['name_en' => $name]);
                $tagIds[] = $tag->id;
            }
            $question->tags()->sync($tagIds);
        }

        // Auto-follow own question
        DB::table('question_follows')->insertOrIgnore([
            'question_id' => $question->id,
            'user_id'     => auth()->id(),
            'created_at'  => now(),
        ]);

        // +2 reputation for asking
        auth()->user()->increment('reputation', 2);

        $this->spamGuard->checkQuestion($question);

        if ($question->status === 'pending') {
            return redirect('/questions')->with('success', 'Your question is awaiting approval.');
        }

        return redirect("/questions/{$question->slug}")->with('success', 'Your question has been published!');
    }

    public function storeAnswer(Request $request, int $questionId)
    {
        if (!auth()->check()) {
            return redirect()->route('login')->with('error', 'Please login to answer.');
        }

        $request->validate(['content' => 'required|string|min:10']);

        $question = Question::findOrFail($questionId);

        $answer = Answer::create([
            'question_id'  => $questionId,
            'user_id'      => auth()->id(),
            'content'      => $request->content,
            'is_anonymous' => $request->boolean('is_anonymous'),
        ]);

        $question->increment('answers_count');

        // +1 reputation for answering
        auth()->user()->increment('reputation', 1);

        $this->spamGuard->checkAnswer($answer);

        if ($request->expectsJson()) {
            return response()->json(['answers_count' => $question->fresh()->answers_count]);
        }

        return back()->with('success', 'Your answer has been posted!');
    }

    public function markBestAnswer(int $questionId, int $answerId)
    {
        $question = Question::findOrFail($questionId);
        if ($question->user_id !== auth()->id() && !in_array(auth()->user()?->role, ['admin', 'editor'])) {
            abort(403);
        }

        Answer::where('question_id', $questionId)->update(['is_best' => false]);
        $answer = Answer::where('id', $answerId)->first();
        $answer->update(['is_best' => true]);
        $question->update(['best_answer_id' => $answerId]);

        // +15 reputation for the answerer
        if ($answer->user_id) {
            User::where('id', $answer->user_id)->increment('reputation', 15);
        }

        return back()->with('success', 'Best answer marked!');
    }

    // ── Comments on answers ──────────────────────────────────────────────────

    public function storeComment(Request $request, int $answerId)
    {
        if (!auth()->check()) abort(401);

        $request->validate(['content' => 'required|string|min:5|max:600']);

        $comment = AnswerComment::create([
            'answer_id'    => $answerId,
            'user_id'      => auth()->id(),
            'content'      => $request->content,
            'is_anonymous' => $request->boolean('is_anonymous'),
        ]);

        if ($request->expectsJson()) {
            return response()->json([
                'id'         => $comment->id,
                'content'    => $comment->content,
                'user'       => $comment->is_anonymous ? 'Anonymous' : auth()->user()->name,
                'created_at' => $comment->created_at->diffForHumans(),
            ]);
        }

        return back()->with('success', 'Comment added.');
    }

    // ── Follow / unfollow question ───────────────────────────────────────────

    public function toggleFollow(int $questionId)
    {
        if (!auth()->check()) return response()->json(['error' => 'Login required'], 401);

        $exists = DB::table('question_follows')
            ->where('question_id', $questionId)->where('user_id', auth()->id())->exists();

        if ($exists) {
            DB::table('question_follows')->where('question_id', $questionId)->where('user_id', auth()->id())->delete();
            return response()->json(['following' => false]);
        }

        DB::table('question_follows')->insertOrIgnore([
            'question_id' => $questionId,
            'user_id'     => auth()->id(),
            'created_at'  => now(),
        ]);
        return response()->json(['following' => true]);
    }

    // ── Bookmark question ────────────────────────────────────────────────────

    public function toggleBookmark(int $questionId)
    {
        if (!auth()->check()) return response()->json(['error' => 'Login required'], 401);

        $removed = DB::table('bookmarks')
            ->whereIn('bookmarkable_type', Bookmark::typesFor(Question::class))
            ->where('bookmarkable_id', $questionId)
            ->where('user_id', auth()->id())->delete();

        if ($removed) {
            return response()->json(['bookmarked' => false]);
        }

        DB::table('bookmarks')->insert([
            'bookmarkable_type' => Question::class,
            'bookmarkable_id'   => $questionId,
            'user_id'           => auth()->id(),
            'created_at'        => now(),
            'updated_at'        => now(),
        ]);
        return response()->json(['bookmarked' => true]);
    }

    // ── Flag question ────────────────────────────────────────────────────────

    public function flagQuestion(Request $request, int $questionId)
    {
        if (!auth()->check()) return response()->json(['error' => 'Login required'], 401);

        $request->validate(['reason' => 'required|in:spam,off-topic,duplicate,inappropriate', 'note' => 'nullable|string|max:300']);

        DB::table('question_flags')->updateOrInsert(
            ['question_id' => $questionId, 'user_id' => auth()->id()],
            ['reason' => $request->reason, 'note' => $request->note, 'resolved' => false, 'created_at' => now(), 'updated_at' => now()]
        );

        return response()->json(['flagged' => true]);
    }

    // ── Close question ───────────────────────────────────────────────────────

    public function closeQuestion(Request $request, int $questionId)
    {
        $question = Question::findOrFail($questionId);
        if (!in_array(auth()->user()?->role, ['admin', 'editor'])) abort(403);

        $request->validate(['reason' => 'required|string|max:255', 'duplicate_of' => 'nullable|integer']);

        $question->update([
            'status'        => 'closed',
            'closed_reason' => $request->reason,
            'duplicate_of'  => $request->duplicate_of,
        ]);

        return back()->with('success', 'Question closed.');
    }

    public function reopenQuestion(int $questionId)
    {
        $question = Question::findOrFail($questionId);
        if (!in_array(auth()->user()?->role, ['admin', 'editor'])) abort(403);

        $question->update(['status' => 'open', 'closed_reason' => null, 'duplicate_of' => null]);

        return back()->with('success', 'Question reopened.');
    }

    // ── Vote on question ─────────────────────────────────────────────────────

    /**
     * Minimum reputation to cast a downvote (Stack Overflow-style privilege gate), so a
     * fresh/throwaway account can't pile on downvotes. Upvoting stays open to everyone.
     */
    private const MIN_REPUTATION_TO_DOWNVOTE = 15;

    public function voteQuestion(Request $request, int $questionId)
    {
        $question = Question::findOrFail($questionId);
        $newVote  = $request->input('vote') === 'up' ? 1 : -1;
        $userId   = auth()->id();

        abort_if($question->user_id === $userId, 422, 'You cannot vote on your own question.');
        abort_if($newVote < 0 && (auth()->user()->reputation ?? 0) < self::MIN_REPUTATION_TO_DOWNVOTE, 422,
            'You need at least ' . self::MIN_REPUTATION_TO_DOWNVOTE . ' reputation to downvote.');

        $existing = DB::table('question_votes')
            ->where('question_id', $questionId)->where('user_id', $userId)->first();

        if ($existing) {
            if ($existing->vote === $newVote) {
                DB::table('question_votes')->where('id', $existing->id)->delete();
                $question->decrement('votes', $newVote);
                if ($question->user_id) User::where('id', $question->user_id)->decrement('reputation', $newVote > 0 ? 10 : -2);
                $newVote = 0;
            } else {
                DB::table('question_votes')->where('id', $existing->id)->update(['vote' => $newVote]);
                $question->increment('votes', $newVote * 2);
                if ($question->user_id) User::where('id', $question->user_id)->increment('reputation', $newVote > 0 ? 12 : -12);
            }
        } else {
            DB::table('question_votes')->insert(['question_id' => $questionId, 'user_id' => $userId, 'vote' => $newVote, 'created_at' => now()]);
            $question->increment('votes', $newVote);
            if ($question->user_id) User::where('id', $question->user_id)->increment('reputation', $newVote > 0 ? 10 : -2);
        }

        return response()->json(['votes' => $question->fresh()->votes, 'userVote' => $newVote]);
    }

    // ── Vote on answer ───────────────────────────────────────────────────────

    public function voteAnswer(Request $request, int $answerId)
    {
        $answer  = Answer::findOrFail($answerId);
        $newVote = $request->input('vote') === 'up' ? 1 : -1;
        $userId  = auth()->id();

        abort_if($answer->user_id === $userId, 422, 'You cannot vote on your own answer.');
        abort_if($newVote < 0 && (auth()->user()->reputation ?? 0) < self::MIN_REPUTATION_TO_DOWNVOTE, 422,
            'You need at least ' . self::MIN_REPUTATION_TO_DOWNVOTE . ' reputation to downvote.');

        $existing = DB::table('answer_votes')
            ->where('answer_id', $answerId)->where('user_id', $userId)->first();

        if ($existing) {
            if ($existing->vote === $newVote) {
                DB::table('answer_votes')->where('id', $existing->id)->delete();
                $answer->decrement('votes', $newVote);
                if ($answer->user_id) User::where('id', $answer->user_id)->decrement('reputation', $newVote > 0 ? 10 : -2);
                $newVote = 0;
            } else {
                DB::table('answer_votes')->where('id', $existing->id)->update(['vote' => $newVote]);
                $answer->increment('votes', $newVote * 2);
                if ($answer->user_id) User::where('id', $answer->user_id)->increment('reputation', $newVote > 0 ? 12 : -12);
            }
        } else {
            DB::table('answer_votes')->insert(['answer_id' => $answerId, 'user_id' => $userId, 'vote' => $newVote, 'created_at' => now()]);
            $answer->increment('votes', $newVote);
            if ($answer->user_id) User::where('id', $answer->user_id)->increment('reputation', $newVote > 0 ? 10 : -2);
        }

        return response()->json(['votes' => $answer->fresh()->votes, 'userVote' => $newVote]);
    }

    // ── Edit question ────────────────────────────────────────────────────────

    public function edit(int $id)
    {
        $question = Question::findOrFail($id);
        if ($question->user_id !== auth()->id() && !in_array(auth()->user()?->role, ['admin', 'editor'])) {
            abort(403);
        }
        $categories   = Category::where('is_active', true)->orderBy('sort_order')->get();
        $tags         = Tag::orderBy('name_en')->get();
        $selectedTags = $question->tags->pluck('name_en')->implode(', ');

        $saved = $question->customFieldValueMap();
        $customFields = CustomField::activeFor('question')->map(function (CustomField $f) use ($saved) {
            $f->value = $saved[$f->id] ?? null;
            return $f;
        });

        return view('questions.edit', compact('question', 'categories', 'tags', 'selectedTags', 'customFields'));
    }

    public function update(Request $request, int $id)
    {
        $question = Question::findOrFail($id);
        if ($question->user_id !== auth()->id() && !in_array(auth()->user()?->role, ['admin', 'editor'])) {
            abort(403);
        }

        $request->validate([
            'title'       => 'required|string|min:5|max:300',
            'content'     => 'nullable|string',
            'category_id' => 'nullable|exists:categories,id',
        ]);

        // Save revision before overwriting
        QuestionRevision::create([
            'question_id' => $question->id,
            'user_id'     => auth()->id(),
            'title'       => $question->title,
            'content'     => $question->content,
        ]);

        if ($request->title !== $question->title) {
            $slug = Str::slug($request->title);
            $base = $slug; $i = 1;
            while (Question::where('slug', $slug)->where('id', '!=', $id)->exists()) {
                $slug = "{$base}-{$i}"; $i++;
            }
            $question->slug = $slug;
        }

        if ($request->hasFile('featured_image')) {
            $question->featured_image = $this->saveOptimizedThumbnail($request->file('featured_image'), 'questions');
        }

        $question->fill([
            'title'        => $request->title,
            'content'      => $request->content,
            'category_id'  => $request->category_id ?: null,
            'is_anonymous' => $request->boolean('is_anonymous'),
            'edited_at'    => now(),
        ])->save();

        if ($request->filled('tags')) {
            $tagNames = array_filter(array_map('trim', explode(',', $request->tags)));
            $tagIds   = [];
            foreach ($tagNames as $name) {
                $tag      = Tag::firstOrCreate(['slug' => Str::slug($name)], ['name_en' => $name]);
                $tagIds[] = $tag->id;
            }
            $question->tags()->sync($tagIds);
        }

        CustomFieldValues::save($question, 'question', $request->input('custom_fields', []));

        return redirect("/questions/{$question->slug}")->with('success', 'Question updated!');
    }

    // ── Edit answer ──────────────────────────────────────────────────────────

    public function updateAnswer(Request $request, int $answerId)
    {
        $answer = Answer::findOrFail($answerId);
        if ($answer->user_id !== auth()->id() && !in_array(auth()->user()?->role, ['admin', 'editor'])) {
            abort(403);
        }

        $request->validate(['content' => 'required|string|min:10']);

        // Save revision
        AnswerRevision::create([
            'answer_id' => $answer->id,
            'user_id'   => auth()->id(),
            'content'   => $answer->content,
        ]);

        $answer->update(['content' => $request->content, 'edited_at' => now()]);

        return back()->with('success', 'Answer updated!');
    }
}
