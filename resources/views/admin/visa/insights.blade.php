@extends('layouts.admin')
@section('title', 'Visa insights')

@section('content')
<div class="space-y-3">
    <p class="text-sm text-gray-700 dark:text-gray-200">{{ $insights['people'] }} members have a visa profile. No names are shown, and any group smaller than {{ \App\Domains\Visa\Services\VisaSurvey::MIN_GROUP }} is left out.</p>
    <div class="grid md:grid-cols-2 xl:grid-cols-3 gap-3">
        @foreach($insights['groups'] as $name => $rows)
        <section class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 p-4">
            <h2 class="font-bold text-sm text-gray-900 dark:text-white mb-2">{{ $name }}</h2>
            @forelse($rows as $value => $count)
            <div class="flex justify-between gap-2 py-1 border-t border-gray-100 dark:border-gray-700 text-sm text-gray-700 dark:text-gray-200"><span class="min-w-0 break-words">{{ $value }}</span><strong>{{ $count }}</strong></div>
            @empty
            <p class="text-xs text-gray-400">No group is large enough yet.</p>
            @endforelse
        </section>
        @endforeach
    </div>
</div>
@endsection
