@extends('layouts.admin')
@section('title', 'Collected notices')

@section('content')
@php
    use App\Domains\GovInfo\Models\CollectedArticle as Article;
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $field = 'rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 pr-8 text-sm text-gray-900 dark:text-white dark:bg-gray-800 w-full min-w-0';
@endphp
<div class="space-y-4">
    <p class="text-sm"><a href="/admin/gov-sources" class="text-indigo-600 dark:text-indigo-300 font-semibold">← Sources</a></p>
    <form method="GET" class="grid grid-cols-2 lg:grid-cols-4 gap-2">
        <input type="search" name="q" value="{{ $q }}" placeholder="Search title" aria-label="Search title" class="{{ $field }}">
        <select name="source" aria-label="Source" class="{{ $field }}"><option value="">All sources</option>@foreach($sources as $source)<option value="{{ $source->id }}" @selected(request()->integer('source') === $source->id)>{{ $source->displayName() }}</option>@endforeach</select>
        <select name="status" aria-label="Status" class="{{ $field }}"><option value="">Any status</option>@foreach(Article::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach</select>
        <button class="px-4 py-2 rounded-lg border border-gray-300 dark:border-gray-600 text-sm font-semibold text-gray-700 dark:text-gray-200">Filter</button>
    </form>

    <p class="text-xs text-gray-500">Posts are saved as drafts. Before publishing, check the facts against the original, and look for the KOGL Type 1 (공공누리 제1유형) mark that allows reuse.</p>

    <ul class="{{ $card }} divide-y divide-gray-100 dark:divide-gray-700">
        @forelse($articles as $article)
        <li class="p-3 sm:p-4">
            <p class="font-semibold text-gray-900 dark:text-white break-words" lang="ko">{{ $article->title }}
                <span class="ml-1 text-xs font-semibold px-2 py-0.5 rounded-full {{ ['new' => 'bg-green-100 text-green-800', 'changed' => 'bg-amber-100 text-amber-800'][$article->status] ?? 'bg-gray-100 text-gray-600' }}">{{ Article::STATUSES[$article->status] ?? $article->status }}</span>
            </p>
            <p class="text-xs text-gray-500 mt-1">{{ $article->source?->displayName() }} · {{ $article->published_at ? 'published ' . $article->published_at->format('j M Y') : 'no date given' }} · collected {{ $article->created_at->diffForHumans() }}@if($article->version > 1) · version {{ $article->version }}@endif</p>
            @if($article->body)
            <details class="mt-1 text-sm text-gray-600 dark:text-gray-300"><summary class="cursor-pointer text-xs text-gray-400">Text</summary><p class="mt-1 whitespace-pre-line break-words" lang="ko">{{ \Illuminate\Support\Str::limit($article->body, 3000) }}</p></details>
            @endif
            @if($article->url)<a href="{{ $article->url }}" target="_blank" rel="noopener noreferrer nofollow" class="text-xs text-indigo-600 dark:text-indigo-300 break-all">Original notice ↗</a>@endif
            <div class="mt-2 flex flex-wrap items-center gap-2">
                @if($article->post)
                    <a href="/posts/{{ $article->post->id }}/edit" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 text-xs font-semibold text-gray-700 dark:text-gray-200">Open {{ $article->post->status === 'published' ? 'post' : 'draft' }}</a>
                    <span class="text-xs text-gray-400">{{ $article->post->status }}@if($article->status === 'changed') · the notice has changed since; check the post @endif</span>
                @elseif($article->status !== 'duplicate')
                    <form method="POST" action="/admin/gov-sources/articles/{{ $article->id }}/draft" onsubmit="this.querySelector('button').disabled = true; this.querySelector('button').textContent = 'Writing…'">@csrf
                        <button class="px-3 py-1.5 rounded-lg bg-indigo-600 text-white text-xs font-semibold disabled:opacity-60">Write Nepali post</button>
                    </form>
                    @if($article->draft_error)<span class="text-xs text-red-600">{{ $article->draft_error }}</span>@endif
                @endif
            </div>
        </li>
        @empty
        <li class="p-8 text-center text-gray-400 text-sm">Nothing collected yet. Test a source, switch it on, then press Collect now.</li>
        @endforelse
    </ul>
    <div>{{ $articles->links() }}</div>
</div>
@endsection
