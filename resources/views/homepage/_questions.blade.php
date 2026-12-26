@php
$_questions = \Illuminate\Support\Facades\Cache::remember('home_latest_questions', 300, fn() =>
    \App\Models\QnA\Question::withCount('answers')
        ->where('status', '!=', 'pending')
        ->where('is_private', false)
        ->latest()
        ->limit(3)
        ->get()
);
@endphp
<div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-4">
    <div class="flex items-center justify-between mb-3">
        <h3 class="font-bold text-gray-900 dark:text-white text-sm">Latest questions</h3>
        <a href="/questions" class="text-xs font-semibold text-brand-600">See all</a>
    </div>
    @forelse($_questions as $question)
    <a href="/questions/{{ $question->slug }}" class="block py-2 border-t border-gray-50 dark:border-gray-700 first:border-0">
        <p class="text-sm font-medium text-gray-800 dark:text-gray-200 line-clamp-2 font-nepali">{{ $question->title }}</p>
        <p class="text-xs text-gray-400">{{ $question->answers_count }} {{ \Illuminate\Support\Str::plural('answer', $question->answers_count) }}</p>
    </a>
    @empty
    <p class="text-xs text-gray-400">No questions yet.</p>
    @endforelse
</div>
