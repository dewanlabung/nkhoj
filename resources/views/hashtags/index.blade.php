@extends('layouts.app')
@section('title', 'Hashtags')
@section('content')
@php $box = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4'; @endphp
<div class="space-y-4">
    <div class="rounded-2xl p-5 bg-gradient-to-br from-brand-500 to-indigo-800 text-white">
        <h1 class="text-2xl font-bold"># Hashtags</h1>
        <p class="text-sm text-white/80">Follow what you care about and read it in one feed.</p>
    </div>
    <form method="GET" action="/hashtags" role="search">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search hashtags" aria-label="Search hashtags" class="w-full rounded-full border-gray-200 dark:bg-gray-800 dark:border-gray-700 text-sm px-4">
    </form>
    @auth
    <nav class="flex border-b border-gray-200 dark:border-gray-700 text-sm font-semibold">
        @foreach(['feed' => 'For You', 'following' => 'Following ' . count($followed), 'discover' => 'Discover'] as $key => $label)
        <a href="/hashtags?tab={{ $key }}" class="flex-1 text-center py-2.5 border-b-2 {{ $tab === $key ? 'border-brand-500 text-brand-600' : 'border-transparent text-gray-500' }}">{{ $label }}</a>
        @endforeach
    </nav>
    @endauth
    @include('badges._flash')

    @if($tab === 'search')
        @forelse($results as $tag) @include('hashtags._tile') @empty <p class="text-center text-gray-400 py-10">No hashtag matches “{{ $q }}”.</p> @endforelse

    @elseif($tab === 'feed')
        <div class="grid lg:grid-cols-[minmax(0,1fr)_300px] gap-6 items-start">
            <div class="space-y-3 min-w-0">
                @if($posts->total())
                    @include('partials.posts-feed', ['followedTags' => $followed])
                    {{ $posts->links() }}
                @else
                    <p class="text-center text-gray-400 py-10">Nothing here yet. <a href="/hashtags?tab=discover" class="text-brand-600 font-semibold">Find hashtags to follow</a>.</p>
                @endif
            </div>
            <aside class="hidden lg:block {{ $box }}">
                <div class="flex justify-between text-sm mb-2"><h2 class="font-bold text-gray-900 dark:text-white">Hashtags you follow</h2><a href="/hashtags?tab=following" class="text-brand-600 font-semibold">Manage</a></div>
                @forelse(\App\Models\Blog\Tag::whereIn('id', $followed)->orderBy('name_en')->get() as $item)
                <a href="/hashtags/{{ $item->slug }}" class="block py-1.5 text-sm text-gray-600 dark:text-gray-300 truncate">#{{ $item->name }}</a>
                @empty
                <p class="text-xs text-gray-400">None yet.</p>
                @endforelse
            </aside>
        </div>

    @elseif($tab === 'following')
        <p class="text-xs text-gray-400 text-right">{{ count($followed) }} / {{ $settings['limit'] }}</p>
        <div class="grid md:grid-cols-2 gap-2">
        @forelse($mine as $tag)
        <div class="flex items-center gap-2 min-w-0">
            <div class="flex-1 min-w-0">@include('hashtags._tile')</div>
            @if($settings['summary'])
            <form method="POST" action="/hashtags/{{ $tag->id }}/bell">@csrf
                <button class="w-10 h-10 rounded-lg border border-gray-200 dark:border-gray-700 {{ in_array($tag->id, $bells) ? '' : 'opacity-40 grayscale' }}" aria-pressed="{{ in_array($tag->id, $bells) ? 'true' : 'false' }}" title="Include in summary">🔔</button>
            </form>
            @endif
        </div>
        @empty
        <p class="md:col-span-2 text-center text-gray-400 py-8">You are not following any hashtags yet.</p>
        @endforelse
        </div>

        @if($settings['summary'])
        <form method="POST" action="/hashtags/summary" class="{{ $box }} space-y-3 text-sm text-gray-700 dark:text-gray-300">
            @csrf
            <h2 class="font-bold text-gray-900 dark:text-white">Summary</h2>
            <p class="text-xs text-gray-500">One notification with the number of new posts. Use the bell to leave a hashtag out.</p>
            <select name="frequency" aria-label="How often" class="w-full rounded-lg border-gray-200 dark:bg-gray-700 dark:border-gray-600 text-sm">
                @if($settings['daily'])<option value="daily" @selected($frequency === 'daily')>Daily</option>@endif
                @if($settings['weekly'])<option value="weekly" @selected($frequency === 'weekly')>Weekly</option>@endif
                <option value="off" @selected($frequency === 'off')>Off</option>
            </select>
            @if($settings['email'])<label class="flex items-center gap-2"><input type="checkbox" name="email" value="1" @checked($byEmail)> Email it to me too</label>@endif
            <button class="px-4 py-2 rounded-lg bg-brand-500 text-white font-semibold">Save</button>
        </form>
        @endif

        @if($muted->isNotEmpty())
        <div class="{{ $box }}">
            <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">Muted</h2>
            @foreach($muted as $tag)
            <form method="POST" action="/hashtags/{{ $tag->id }}/mute" class="flex justify-between py-1 text-sm">@csrf
                <span class="text-gray-600 dark:text-gray-300">#{{ $tag->name }}</span><button class="text-brand-600 font-semibold">Unmute</button>
            </form>
            @endforeach
        </div>
        @endif

    @else
        @forelse($lists as $title => $list)
        <section class="space-y-2">
            <h2 class="text-sm font-bold text-gray-500 uppercase tracking-widest">{{ $title }}</h2>
            <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-2">@foreach($list as $tag) @include('hashtags._tile') @endforeach</div>
        </section>
        @empty
        <p class="text-center text-gray-400 py-10">No hashtags to discover yet. Add #words to your posts.</p>
        @endforelse
    @endif
</div>
@endsection
