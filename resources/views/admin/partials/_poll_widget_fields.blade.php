{{-- Settings for the Voting Poll widget. --}}
@php
    $_mode = old('config.poll_mode', $pollConfig['poll_mode'] ?? 'latest');
    $_chosen = (int) old('config.poll_id', $pollConfig['poll_id'] ?? 0);
    $_field = 'w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2';
@endphp
<div x-show="type === 'voting_poll'" x-cloak x-data="{ mode: '{{ $_mode }}' }" class="space-y-2">
    <label class="block text-xs font-semibold text-gray-600 dark:text-gray-400">Which poll
        <select name="config[poll_mode]" x-model="mode" class="{{ $_field }} mt-1">
            <option value="latest">Newest poll</option>
            <option value="random">A different open poll each time</option>
            <option value="chosen">One I choose</option>
        </select>
    </label>
    <label x-show="mode === 'chosen'" class="block text-xs font-semibold text-gray-600 dark:text-gray-400">Poll
        <select name="config[poll_id]" :disabled="mode !== 'chosen' || type !== 'voting_poll'" class="{{ $_field }} mt-1">
            @foreach(\App\Domains\Blog\Models\Poll::where('audience', 'public')->latest()->limit(100)->get(['id', 'question']) as $_p)
            <option value="{{ $_p->id }}" @selected($_chosen === $_p->id)>{{ \Illuminate\Support\Str::limit($_p->question, 60) }}</option>
            @endforeach
        </select>
    </label>
    <p class="text-xs text-gray-400">Choose "Sidebar (all pages)" to show it beside every page. Only public polls are shown.</p>
</div>
