@extends('layouts.app')
@section('title', $community->name . ' – Nkhoj Communities')

@section('content')
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm overflow-hidden mb-6">
    <div class="h-32 relative" style="background:{{ $community->cover_url ? "url('{$community->cover_url}') center/cover" : 'linear-gradient(135deg,#059669,#0d9488)' }}"></div>
    <div class="p-5">
        <div class="flex items-start justify-between flex-wrap gap-3">
            <div>
                <h1 class="text-xl font-black text-gray-900 dark:text-white">{{ $community->name }}</h1>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">
                    {{ ucfirst($community->privacy) }} · {{ $community->members_count }} members · {{ $community->posts_count }} posts
                    @if($community->topic) · {{ $community->topic->name_en }} @endif
                </p>
            </div>
            <div class="flex items-center gap-2">
                @auth
                    @if($membershipStatus === 'approved')
                        @if($isAdminOrMod)
                        <a href="/communities/{{ $community->slug }}/settings" class="px-4 py-2 rounded-xl text-sm font-semibold bg-gray-100 dark:bg-gray-700 text-gray-700 dark:text-gray-300 hover:bg-gray-200">Settings</a>
                        @endif
                        <form method="POST" action="/communities/{{ $community->slug }}/leave" onsubmit="return confirm('Leave this community?')">
                            @csrf
                            <button class="px-4 py-2 rounded-xl text-sm font-semibold bg-red-50 dark:bg-red-900/20 text-red-600 hover:bg-red-100">Leave</button>
                        </form>
                    @elseif($membershipStatus === 'pending')
                        <span class="px-4 py-2 rounded-xl text-sm font-semibold bg-amber-50 dark:bg-amber-900/20 text-amber-600">Request pending</span>
                    @else
                        <form method="POST" action="/communities/{{ $community->slug }}/join">
                            @csrf
                            <button class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">
                                {{ $community->privacy === 'public' ? 'Join' : 'Request to Join' }}
                            </button>
                        </form>
                    @endif
                @else
                    <a href="/login" class="px-5 py-2 rounded-xl text-sm font-bold text-white" style="background:linear-gradient(135deg,#059669,#0d9488)">Sign in to join</a>
                @endauth
            </div>
        </div>
        @if($community->description)
        <p class="text-sm text-gray-600 dark:text-gray-300 mt-3">{{ $community->description }}</p>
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
                <form method="POST" action="/communities/{{ $community->slug }}/members/{{ $pm->user_id }}/approve">
                    @csrf
                    <button class="text-xs font-semibold text-emerald-600 hover:underline">Approve</button>
                </form>
                <form method="POST" action="/communities/{{ $community->slug }}/members/{{ $pm->user_id }}/reject">
                    @csrf
                    <button class="text-xs font-semibold text-red-500 hover:underline">Reject</button>
                </form>
            </div>
        </div>
        @endforeach
    </div>
</div>
@endif

@auth
@if($canPost)
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm p-5 mb-5">
    <form method="POST" action="/communities/{{ $community->slug }}/posts">
        @csrf
        <textarea name="body" rows="3" maxlength="5000" required placeholder="Share something with {{ $community->name }}…"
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
            <form method="POST" action="/communities/{{ $community->slug }}/posts/{{ $post->id }}/approve">
                @csrf
                <button class="text-emerald-600 font-semibold hover:underline">Approve</button>
            </form>
            <form method="POST" action="/communities/{{ $community->slug }}/posts/{{ $post->id }}/reject">
                @csrf
                <button class="text-red-500 font-semibold hover:underline">Reject</button>
            </form>
            @endif

            @if($post->user_id === auth()->id() || $isAdminOrMod)
            <form method="POST" action="/communities/{{ $community->slug }}/posts/{{ $post->id }}" onsubmit="return confirm('Delete this post?')">
                @csrf @method('DELETE')
                <button class="text-red-400 hover:underline">Delete</button>
            </form>
            @endif
        </div>

        @auth
        @if($canPost)
        <form method="POST" action="/community-posts/{{ $post->id }}/comments" class="mt-3 flex gap-2">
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
    const res = await fetch(`/community-posts/${postId}/like`, {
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
