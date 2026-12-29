@extends('layouts.admin')
@section('title', 'Polls')

@section('content')
<div x-data="{
    selected: [],
    bulkAction: '',
    toggleAll(e) {
        const boxes = document.querySelectorAll('.poll-checkbox');
        this.selected = e.target.checked ? [...boxes].map(b => parseInt(b.value)) : [];
    }
}">
<div x-show="selected.length > 0" x-cloak
     class="mb-5 bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl px-4 py-3 flex flex-wrap items-center gap-3">
    <span class="text-sm font-semibold text-blue-700 dark:text-blue-400" x-text="`${selected.length} poll(s) selected`"></span>
    <form method="POST" action="/admin/polls/bulk" class="flex flex-wrap items-center gap-2">
        @csrf
        <template x-for="id in selected" :key="id">
            <input type="hidden" name="ids[]" :value="id">
        </template>
        <select name="action" x-model="bulkAction"
                class="text-sm border border-blue-300 dark:border-blue-700 rounded-lg px-3 py-1.5 bg-white dark:bg-gray-800 dark:text-white focus:outline-none focus:ring-2 focus:ring-blue-400">
            <option value="">— choose action —</option>
            <option value="close">Close early</option>
            <option value="delete">Delete</option>
        </select>
        <button type="submit"
                @click.prevent="
                    if (!bulkAction) return;
                    if (bulkAction === 'delete' && !confirm('Delete ' + selected.length + ' poll(s) permanently?')) return;
                    $el.closest('form').submit();
                "
                class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white text-sm font-semibold rounded-lg transition-colors">
            Apply
        </button>
        <button type="button" @click="selected = []; document.querySelectorAll('.poll-checkbox, #check-all').forEach(b => b.checked = false)"
                class="text-sm text-gray-500 hover:text-gray-700 px-2 py-1.5">Clear</button>
    </form>
</div>
<div class="mb-6">
    <h2 class="text-xl font-bold text-gray-900 dark:text-white mb-1">Polls</h2>
    <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">Manage community polls</p>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-4">
        @foreach([
            ['Total', $stats['total'], 'text-gray-700 dark:text-white', 'bg-gray-50 dark:bg-gray-800'],
            ['Active', $stats['active'], 'text-green-600', 'bg-green-50 dark:bg-green-900/20'],
            ['Expired / Closed', $stats['expired'], 'text-red-500', 'bg-red-50 dark:bg-red-900/20'],
            ['Total Votes', $stats['votes'], 'text-brand-600', 'bg-brand-50 dark:bg-brand-900/20'],
        ] as [$label, $count, $text, $bg])
        <div class="rounded-xl {{ $bg }} p-4 text-center">
            <p class="text-2xl font-bold {{ $text }}">{{ $count }}</p>
            <p class="text-xs text-gray-500 mt-0.5">{{ $label }}</p>
        </div>
        @endforeach
    </div>
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Create poll --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5"
         x-data="{ optCount: 3 }">
        <h3 class="font-bold text-gray-900 dark:text-white mb-4">Create Poll</h3>
        <form method="POST" action="/admin/polls" class="space-y-3">
            @csrf
            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1">Question *</label>
                <textarea name="question" rows="2" required placeholder="What do you think about...?"
                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500 resize-none"></textarea>
            </div>

            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1">Options</label>
                <div class="space-y-2">
                    <template x-for="i in optCount" :key="i">
                        <input type="text" :name="'options[' + (i-1) + ']'"
                            :placeholder="'Option ' + i"
                            class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    </template>
                </div>
                <button type="button" @click="optCount++"
                    class="mt-2 text-xs text-brand-600 hover:underline">+ Add option</button>
            </div>

            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1">Topic <span class="font-normal text-gray-400">(optional)</span></label>
                <select name="category_id" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                    <option value="">— No Topic —</option>
                    @foreach($topics as $t)
                    <option value="{{ $t->id }}">{{ $t->icon }} {{ $t->name_en }}</option>
                    @foreach($t->children as $sub)
                    <option value="{{ $sub->id }}">&nbsp;&nbsp;↳ {{ $sub->icon }} {{ $sub->name_en }}</option>
                    @endforeach
                    @endforeach
                </select>
            </div>

            <div>
                <label class="text-xs font-semibold text-gray-600 dark:text-gray-400 block mb-1">Expires At <span class="font-normal text-gray-400">(optional)</span></label>
                <input type="datetime-local" name="expires_at"
                    class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
            </div>

            <label class="flex items-center gap-2 text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                <input type="checkbox" name="allow_multiple" value="1" class="rounded border-gray-300">
                Allow multiple choice
            </label>

            <button class="w-full py-2.5 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors">
                Create Poll
            </button>
        </form>
    </div>

    {{-- Polls list --}}
    <div class="lg:col-span-2 space-y-4">

        {{-- Filters + per-page --}}
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm px-5 py-3 flex items-center justify-between flex-wrap gap-2">
            <label class="flex items-center gap-1.5 text-xs text-gray-400 cursor-pointer">
                <input type="checkbox" id="check-all" @change="toggleAll($event)" class="rounded border-gray-300">
                Select all
            </label>
            <form method="GET" class="flex items-center gap-2 flex-wrap">
                <select name="status" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    <option value="">All statuses</option>
                    <option value="active" {{ request('status') === 'active' ? 'selected' : '' }}>Active</option>
                    <option value="expired" {{ request('status') === 'expired' ? 'selected' : '' }}>Expired / closed</option>
                </select>
                <select name="category_id" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    <option value="">All topics</option>
                    @foreach($topics as $t)
                    <option value="{{ $t->id }}" {{ request('category_id') == $t->id ? 'selected' : '' }}>{{ $t->icon }} {{ $t->name_en }}</option>
                    @endforeach
                </select>
                <input type="hidden" name="per_page" value="{{ request('per_page', 20) }}">
            </form>
            <form method="GET" class="flex items-center gap-2">
                <input type="hidden" name="status" value="{{ request('status') }}">
                <input type="hidden" name="category_id" value="{{ request('category_id') }}">
                <select name="per_page" onchange="this.form.submit()" class="text-xs border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-2 py-1.5 focus:outline-none">
                    @foreach([10,20,50,100] as $pp)
                    <option value="{{ $pp }}" {{ request('per_page', 20) == $pp ? 'selected' : '' }}>{{ $pp }} / page</option>
                    @endforeach
                </select>
            </form>
        </div>

        @forelse($polls as $poll)
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5" :class="selected.includes({{ $poll->id }}) ? 'ring-2 ring-blue-300 dark:ring-blue-700' : ''">
            <div class="flex items-start justify-between gap-4 mb-3">
                <input type="checkbox" class="poll-checkbox rounded border-gray-300 mt-1 flex-shrink-0" value="{{ $poll->id }}" x-model="selected">
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-gray-900 dark:text-white">{{ $poll->question }}</p>
                    <div class="flex items-center gap-3 mt-1 text-xs text-gray-400 flex-wrap">
                        <span>By {{ $poll->author?->name }}</span>
                        <span>{{ $poll->created_at->diffForHumans() }}</span>
                        @if($poll->expires_at)
                        <span class="{{ $poll->isExpired() ? 'text-red-500' : 'text-green-500' }}">
                            {{ $poll->isExpired() ? 'Expired' : 'Expires ' . $poll->expires_at->diffForHumans() }}
                        </span>
                        @endif
                        @if($poll->post)
                        <a href="/posts/{{ $poll->post->slug }}" class="text-brand-600 hover:underline" target="_blank">
                            → {{ Str::limit($poll->post->title, 30) }}
                        </a>
                        @endif
                        @if($poll->topic)
                        <span class="bg-brand-50 dark:bg-brand-900/30 text-brand-600 px-2 py-0.5 rounded-full">
                            {{ $poll->topic->icon }} {{ $poll->topic->name_en }}
                        </span>
                        @endif
                        <span class="bg-gray-100 dark:bg-gray-700 text-gray-600 dark:text-gray-300 px-2 py-0.5 rounded-full font-mono">
                            [poll:{{ $poll->id }}]
                        </span>
                    </div>
                </div>
                <div class="flex items-center gap-3 flex-shrink-0">
                    <a href="/polls/{{ $poll->id }}" class="text-xs text-gray-500 hover:text-gray-700">View</a>
                    <a href="/polls/{{ $poll->id }}/edit" class="text-xs text-brand-600 hover:underline">Edit</a>
                    @if(!$poll->isExpired())
                    <form method="POST" action="/admin/polls/{{ $poll->id }}/close" onsubmit="return confirm('Close this poll now?')">
                        @csrf
                        <button class="text-xs text-gray-400 hover:text-gray-600">Close early</button>
                    </form>
                    @endif
                    <form method="POST" action="/admin/polls/{{ $poll->id }}" onsubmit="return confirm('Delete poll?')">
                        @csrf @method('DELETE')
                        <button class="text-xs text-red-400 hover:text-red-600">Delete</button>
                    </form>
                </div>
            </div>

            {{-- Options with vote bars --}}
            @php $total = $poll->totalVotes(); @endphp
            <div class="space-y-2">
                @foreach($poll->options as $opt)
                @php $pct = $total > 0 ? round(($opt->votes_count / $total) * 100) : 0; @endphp
                <div class="relative">
                    <div class="flex items-center justify-between text-xs text-gray-600 dark:text-gray-300 mb-1">
                        <span>{{ $opt->text }}</span>
                        <span class="font-semibold">{{ $opt->votes_count }} <span class="font-normal text-gray-400">({{ $pct }}%)</span></span>
                    </div>
                    <div class="h-2 bg-gray-100 dark:bg-gray-700 rounded-full overflow-hidden">
                        <div class="h-full bg-brand-500 rounded-full transition-all" style="width:{{ $pct }}%"></div>
                    </div>
                </div>
                @endforeach
            </div>
            <p class="text-xs text-gray-400 mt-3">{{ $total }} total votes</p>
        </div>
        @empty
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-16 text-center text-gray-400">
            <p class="text-4xl mb-3">📊</p>
            <p>No polls yet. Create one!</p>
        </div>
        @endforelse
        <div>{{ $polls->links() }}</div>
    </div>
</div>
</div>{{-- end x-data --}}
@endsection
