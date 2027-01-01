@extends('layouts.app')
@section('title', $samaj->name . ' – Nkhoj Samaj')

@section('content')
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm overflow-hidden mb-6">
    <div class="h-32 relative" style="background:{{ $samaj->cover_url ? "url('{$samaj->cover_url}') center/cover" : 'linear-gradient(135deg,#059669,#0d9488)' }}"></div>
    <div class="p-5">
        <div class="flex items-start justify-between flex-wrap gap-3">
            <div>
                <h1 class="text-xl font-black text-gray-900 dark:text-white">{{ $samaj->name }}</h1>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">
                    {{ ucfirst($samaj->privacy) }} · {{ $samaj->members_count }} members · {{ $samaj->posts_count }} posts
                    @if($samaj->topic) · {{ $samaj->topic->name_en }} @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                @auth
                    @if($membershipStatus === 'approved')
                        @if($isAdminOrMod)
                        <a href="/samaj/{{ $samaj->slug }}/settings" class="px-4 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200">Settings</a>
                        @endif
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/leave" onsubmit="return confirm('Leave this Samaj?')">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-red-50 dark:bg-red-900/20 text-red-600 hover:bg-red-100">Leave</button>
                        </form>
                    @elseif($membershipStatus === 'pending')
                        <span class="px-4 py-2 rounded-xl text-sm font-semibold bg-amber-50 dark:bg-amber-900/20 text-amber-600">Request pending</span>
                    @elseif($membershipStatus === 'invited')
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite/accept">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Accept invite</button>
                        </form>
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/invite/decline">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200">Decline</button>
                        </form>
                    @else
                        <form method="POST" action="/samaj/{{ $samaj->slug }}/join">
                            @csrf
                            <button class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">
                                {{ $samaj->privacy === 'public' ? 'Join' : 'Request to Join' }}
                            </button>
                        </form>
                    @endif
                @else
                    <a href="/login" class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Sign in to join</a>
                @endauth
            </div>
        </div>
        @if($samaj->description)
        <p class="text-sm text-gray-600 dark:text-gray-300 mt-3">{{ $samaj->description }}</p>
        @endif
        @if($samaj->mission || $samaj->goals)
        <div class="grid sm:grid-cols-2 gap-3 mt-4">
            @if($samaj->mission)
            <div class="bg-emerald-50 dark:bg-emerald-900/20 rounded-xl p-3">
                <p class="text-xs font-bold text-emerald-700 dark:text-emerald-400 uppercase tracking-wide mb-1">Mission</p>
                <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $samaj->mission }}</p>
            </div>
            @endif
            @if($samaj->goals)
            <div class="bg-teal-50 dark:bg-teal-900/20 rounded-xl p-3">
                <p class="text-xs font-bold text-teal-700 dark:text-teal-400 uppercase tracking-wide mb-1">Goals</p>
                <p class="text-sm text-gray-700 dark:text-gray-300 whitespace-pre-line">{{ $samaj->goals }}</p>
            </div>
            @endif
        </div>
        @endif
        @if($samaj->rules)
        <details class="mt-3">
            <summary class="text-xs font-semibold text-gray-500 cursor-pointer">Rules</summary>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-2 whitespace-pre-line">{{ $samaj->rules }}</p>
        </details>
        @endif
    </div>
</div>

@if(session('success'))
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('success') }}</div>
@endif
@if(session('error'))
<div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('error') }}</div>
@endif

@if($isAdminOrMod && $pendingMembers->isNotEmpty())
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Pending join requests ({{ $pendingMembers->count() }})</h2>
    <div class="space-y-2">
        @foreach($pendingMembers as $pm)
        <div class="flex items-center justify-between">
            <span class="text-sm text-gray-700 dark:text-gray-300">{{ $pm->user->name ?? 'Unknown' }}</span>
            <div class="flex gap-2">
                <form method="POST" action="/samaj/{{ $samaj->slug }}/members/{{ $pm->user_id }}/approve">
                    @csrf
                    <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                </form>
                <form method="POST" action="/samaj/{{ $samaj->slug }}/members/{{ $pm->user_id }}/reject">
                    @csrf
                    <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

@if($samaj->module_timeline)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Timeline</h2>

    @if($isAdminOrMod)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline" class="grid sm:grid-cols-4 gap-2 mb-4">
        @csrf
        <select name="type" class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            @foreach(['milestone' => 'Milestone', 'meeting' => 'Meeting', 'event' => 'Event', 'announcement' => 'Announcement'] as $val => $label)
            <option value="{{ $val }}">{{ $label }}</option>
            @endforeach
        </select>
        <input type="date" name="occurred_on" required class="sm:col-span-1 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <input type="text" name="title" required maxlength="160" placeholder="Title" class="sm:col-span-2 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea name="body" maxlength="5000" placeholder="What happened (optional)" rows="2" class="sm:col-span-4 px-2 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <button class="sm:col-span-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Add to timeline</button>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($timelineEntries as $entry)
        <div class="border-l-2 border-emerald-200 dark:border-emerald-800 pl-3">
            <p class="text-xs text-gray-400">{{ $entry->occurred_on->format('M j, Y') }} · {{ ucfirst($entry->type) }}
                @if($entry->status === 'pending')<span class="text-amber-600 font-semibold">· awaiting a second admin's approval</span>@endif
            </p>
            <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $entry->title }}</p>
            @if($entry->body)<p class="text-sm text-gray-600 dark:text-gray-300 whitespace-pre-line">{{ $entry->body }}</p>@endif
            @if($isAdminOrMod && $entry->status === 'pending' && $entry->created_by_id !== auth()->id())
            <div class="flex gap-2 mt-1">
                <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline/{{ $entry->id }}/approve">
                    @csrf
                    <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                </form>
                <form method="POST" action="/samaj/{{ $samaj->slug }}/timeline/{{ $entry->id }}/reject">
                    @csrf
                    <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                </form>
            </div>
            @endif
        </div>
        @empty
        <p class="text-sm text-gray-400">No timeline entries yet.</p>
        @endforelse
    </div>
</div>
@endif

@if($samaj->module_proposals)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-3">Proposals</h2>

    @if($canPost)
    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals" class="space-y-2 mb-4">
        @csrf
        <input type="text" name="title" required maxlength="160" placeholder="Proposal title" class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
        <textarea name="body" required maxlength="5000" rows="2" placeholder="What are we deciding?" class="w-full px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs resize-none"></textarea>
        <div class="flex gap-2">
            <input type="datetime-local" name="voting_deadline" required class="flex-1 px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs">
            <button class="px-4 py-2 rounded-lg text-xs font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Open for voting</button>
        </div>
    </form>
    @endif

    <div class="space-y-3">
        @forelse($proposals as $p)
        <div class="border border-gray-100 dark:border-gray-700 rounded-xl p-3">
            <div class="flex items-center justify-between">
                <p class="text-sm font-semibold text-gray-800 dark:text-gray-200">{{ $p->title }}</p>
                <span class="text-xs font-semibold px-2 py-0.5 rounded-full
                    {{ $p->status === 'open' ? 'bg-amber-50 dark:bg-amber-900/20 text-amber-600' : ($p->status === 'passed' ? 'bg-emerald-50 dark:bg-emerald-900/20 text-emerald-600' : 'bg-gray-100 dark:bg-gray-700 text-gray-500') }}">
                    {{ ucfirst($p->status) }}
                </span>
            </div>
            <p class="text-sm text-gray-600 dark:text-gray-300 mt-1 whitespace-pre-line">{{ $p->body }}</p>
            <p class="text-xs text-gray-400 mt-2">
                👍 {{ $p->yes_count }} · 👎 {{ $p->no_count }} · 🤷 {{ $p->abstain_count }}
                @if($p->status === 'open') · voting closes {{ $p->voting_deadline->diffForHumans() }} @endif
            </p>

            @if($p->status === 'open' && $canPost)
                @php($myVote = $p->voteBy(auth()->user()))
                <div class="flex gap-2 mt-2">
                    @foreach(['yes' => '👍 Yes', 'no' => '👎 No', 'abstain' => '🤷 Abstain'] as $choice => $label)
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals/{{ $p->id }}/vote">
                        @csrf
                        <input type="hidden" name="choice" value="{{ $choice }}">
                        <button class="text-xs font-semibold px-2 py-1 rounded-lg {{ $myVote?->choice === $choice ? 'bg-emerald-500 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300' }}">{{ $label }}</button>
                    </form>
                    @endforeach
                    @if($isAdminOrMod)
                    <form method="POST" action="/samaj/{{ $samaj->slug }}/proposals/{{ $p->id }}/close" onsubmit="return confirm('Close voting now?')">
                        @csrf
                        <button class="text-xs font-semibold px-2 py-1 rounded-lg bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300">Close now</button>
                    </form>
                    @endif
                </div>
            @endif
        </div>
        @empty
        <p class="text-sm text-gray-400">No proposals yet.</p>
        @endforelse
    </div>
</div>
@endif

@if($samaj->module_qna)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Q&amp;A</h2>
        <div class="flex items-center gap-3 text-xs">
            <a href="/questions?samaj={{ $samaj->slug }}" class="text-brand-600 hover:underline">View all</a>
            @if($canPost)
            <a href="/ask-question?samaj={{ $samaj->slug }}" class="font-semibold text-brand-600 hover:underline">Ask a question</a>
            @endif
        </div>
    </div>
    <div class="space-y-3">
        @forelse($samajQuestions as $q)
        <a href="/questions/{{ $q->slug }}" class="block hover:bg-gray-50 dark:hover:bg-gray-700/30 rounded-lg px-2 py-1.5 -mx-2">
            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $q->title }}</p>
            <p class="text-xs text-gray-400">{{ $q->user?->name ?? 'Anonymous' }} · {{ $q->answers_count }} answers · {{ $q->created_at->diffForHumans() }}</p>
        </a>
        @empty
        <p class="text-sm text-gray-400">No questions yet.</p>
        @endforelse
    </div>
</div>
@endif

@if($samaj->module_articles)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <div class="flex items-center justify-between mb-3">
        <h2 class="font-bold text-sm text-gray-900 dark:text-white">Articles</h2>
        <div class="flex items-center gap-3 text-xs">
            @if($canPost)
            <a href="/posts/create?samaj={{ $samaj->slug }}" class="font-semibold text-brand-600 hover:underline">Write an article</a>
            @endif
        </div>
    </div>
    <div class="space-y-3">
        @forelse($samajArticles as $article)
        <a href="/posts/{{ $article->slug }}" class="block hover:bg-gray-50 dark:hover:bg-gray-700/30 rounded-lg px-2 py-1.5 -mx-2">
            <p class="text-sm font-semibold text-gray-900 dark:text-white truncate">{{ $article->title }}</p>
            <p class="text-xs text-gray-400">{{ $article->author?->name }} · {{ $article->published_at?->diffForHumans() }}</p>
        </a>
        @empty
        <p class="text-sm text-gray-400">No articles yet.</p>
        @endforelse
    </div>
</div>
@endif

@auth
@if($canPost)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <form method="POST" action="/samaj/{{ $samaj->slug }}/posts">
        @csrf
        <textarea name="body" rows="3" maxlength="5000" required placeholder="Share something with {{ $samaj->name }}…"
                  class="w-full px-4 py-2.5 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm focus:outline-none focus:ring-2 focus:ring-emerald-400 resize-none">{{ old('body') }}</textarea>
        @error('body')<p class="text-red-500 text-xs mt-1">{{ $message }}</p>@enderror
        <div class="flex justify-end mt-2">
            <button class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Post</button>
        </div>
    </form>
</div>
@endif
@endauth

<div class="space-y-4">
    @forelse($posts as $post)
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                @if($post->author?->avatar_url)
                <img src="{{ $post->author->avatar_url }}" class="w-8 h-8 rounded-full object-cover">
                @else
                <div class="w-8 h-8 rounded-full bg-gray-200 dark:bg-gray-700"></div>
                @endif
                <div>
                    <p class="text-sm font-semibold text-gray-900 dark:text-white">{{ $post->author->name ?? 'Unknown' }}</p>
                    <p class="text-xs text-gray-400">{{ $post->created_at->diffForHumans() }}</p>
                </div>
            </div>
            @if($post->status === 'pending')
            <span class="text-xs font-semibold px-2 py-0.5 rounded-full bg-amber-50 dark:bg-amber-900/20 text-amber-600">Awaiting approval</span>
            @endif
        </div>
        <p class="text-sm text-gray-700 dark:text-gray-300 mt-3 whitespace-pre-line">{{ $post->body }}</p>

        <div class="flex items-center gap-4 mt-3 text-xs text-gray-400">
            @auth
            <button onclick="toggleLike({{ $post->id }}, this)" data-liked="{{ $post->isLikedBy(auth()->user()) ? '1' : '0' }}"
                    class="flex items-center gap-1 hover:text-emerald-600 {{ $post->isLikedBy(auth()->user()) ? 'text-emerald-600 font-semibold' : '' }}">
                👍 <span class="like-count">{{ $post->likes_count }}</span>
            </button>
            @else
            <span>👍 {{ $post->likes_count }}</span>
            @endauth
            <span>💬 {{ $post->comments_count }}</span>

            @if($post->status === 'pending' && $isAdminOrMod)
            <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}/approve">
                @csrf
                <button class="text-emerald-600 font-semibold hover:underline">Approve</button>
            </form>
            <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}/reject">
                @csrf
                <button class="text-red-500 font-semibold hover:underline">Reject</button>
            </form>
            @endif

            @if($post->user_id === auth()->id() || $isAdminOrMod)
            <form method="POST" action="/samaj/{{ $samaj->slug }}/posts/{{ $post->id }}" onsubmit="return confirm('Delete this post?')">
                @csrf @method('DELETE')
                <button class="text-red-400 hover:underline">Delete</button>
            </form>
            @endif
        </div>

        @auth
        @if($canPost)
        <form method="POST" action="/samaj-posts/{{ $post->id }}/comments" class="mt-3 flex gap-2">
            @csrf
            <input type="text" name="body" maxlength="2000" required placeholder="Write a comment…"
                   class="flex-1 px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-emerald-400">
            <button class="text-xs font-semibold text-emerald-600">Reply</button>
        </form>
        @endif
        @endauth

        @if($post->comments->isNotEmpty())
        <div class="mt-3 space-y-2 pl-2 border-l-2 border-gray-100 dark:border-gray-700">
            @foreach($post->comments as $c)
            <p class="text-xs text-gray-600 dark:text-gray-400"><span class="font-semibold text-gray-800 dark:text-gray-200">{{ $c->user->name ?? 'Unknown' }}</span> {{ $c->body }}</p>
            @endforeach
        </div>
        @endif
    </div>
    @empty
    <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-10 text-center text-gray-400 text-sm">
        No posts yet{{ $canPost ? ' — be the first to share something.' : '.' }}
    </div>
    @endforelse
</div>

<div class="mt-6">{{ $posts->links() }}</div>

@auth
<script>
async function toggleLike(postId, btn) {
    const res = await fetch(`/samaj-posts/${postId}/like`, {
        method: 'POST',
        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
    });
    if (!res.ok) return;
    const data = await res.json();
    btn.querySelector('.like-count').textContent = data.likes_count;
    btn.classList.toggle('text-emerald-600', data.liked);
    btn.classList.toggle('font-semibold', data.liked);
}
</script>
@endauth
@endsection
