@extends('layouts.admin')
@section('title', 'Questions Layout')

@section('content')

@if(session('success'))
<div class="mb-5 px-4 py-2.5 bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 text-green-700 dark:text-green-400 text-sm rounded-xl flex items-center gap-2">
    <svg class="w-4 h-4 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/></svg>
    {{ session('success') }}
</div>
@endif
@if(session('error'))
<div class="mb-5 px-4 py-2.5 bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-800 text-red-700 dark:text-red-400 text-sm rounded-xl">
    {{ session('error') }}
</div>
@endif

<div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Tab ordering panel --}}
    <div class="lg:col-span-2">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
            <form method="POST" action="/admin/questions-layout" id="questions-layout-form">
            @csrf
            <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-gray-900 dark:text-white text-sm">Tab Order & Visibility</h2>
                    <p class="text-xs text-gray-500 dark:text-gray-400 mt-0.5">Drag rows to reorder. Toggle to show or hide each tab on /questions.</p>
                </div>
                <button type="submit" id="save-btn"
                    class="px-4 py-2 bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold rounded-lg transition-colors shadow-sm flex items-center gap-2">
                    <svg id="save-spinner" class="hidden w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                    Save Layout
                </button>
            </div>

            <div id="tabs-list" class="divide-y divide-gray-50 dark:divide-gray-700">
                @foreach($tabs as $i => $t)
                <div class="tab-row flex items-center gap-3 px-5 py-3.5 hover:bg-gray-50 dark:hover:bg-gray-700/40 transition-colors cursor-grab active:cursor-grabbing"
                    data-key="{{ $t['key'] }}"
                    data-label="{{ $t['label'] }}"
                    data-enabled="{{ $t['enabled'] ? '1' : '0' }}">

                    <svg class="w-4 h-4 text-gray-300 dark:text-gray-500 flex-shrink-0 pointer-events-none" fill="currentColor" viewBox="0 0 24 24">
                        <path d="M8 6a2 2 0 110-4 2 2 0 010 4zm8 0a2 2 0 110-4 2 2 0 010 4zM8 14a2 2 0 110-4 2 2 0 010 4zm8 0a2 2 0 110-4 2 2 0 010 4zM8 22a2 2 0 110-4 2 2 0 010 4zm8 0a2 2 0 110-4 2 2 0 010 4z"/>
                    </svg>

                    <div class="flex-1 min-w-0">
                        <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $t['label'] }}</p>
                        <p class="text-xs text-gray-400 font-mono">{{ $t['key'] }}</p>
                    </div>

                    <label class="relative inline-flex items-center cursor-pointer flex-shrink-0">
                        <input type="checkbox" class="sr-only toggle-checkbox" {{ $t['enabled'] ? 'checked' : '' }}>
                        <div class="toggle-track w-10 h-5 rounded-full transition-colors {{ $t['enabled'] ? 'bg-brand-500' : 'bg-gray-200 dark:bg-gray-600' }}"></div>
                        <div class="toggle-thumb absolute left-0.5 top-0.5 w-4 h-4 rounded-full bg-white shadow transition-transform {{ $t['enabled'] ? 'translate-x-5' : 'translate-x-0' }}"></div>
                    </label>
                </div>
                @endforeach
            </div>

            <div class="px-5 py-4 border-t border-gray-100 dark:border-gray-700 grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 block mb-1.5">Default tab</label>
                    <select name="default_tab" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        @foreach($tabs as $t)
                        <option value="{{ $t['key'] }}" {{ $defaultTab === $t['key'] ? 'selected' : '' }}>{{ $t['label'] }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Which tab a visitor sees first on /questions.</p>
                </div>
                <div>
                    <label class="text-xs font-semibold text-gray-700 dark:text-gray-300 block mb-1.5">Questions per page</label>
                    <select name="per_page" class="w-full text-sm border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 focus:outline-none focus:ring-2 focus:ring-brand-500">
                        @foreach(\App\Http\Controllers\Admin\QuestionsLayoutController::PER_PAGE_OPTIONS as $n)
                        <option value="{{ $n }}" {{ $perPage === $n ? 'selected' : '' }}>{{ $n }}</option>
                        @endforeach
                    </select>
                    <p class="text-xs text-gray-400 mt-1">Items per page, every tab.</p>
                </div>
            </div>

            {{-- Hidden form fields — populated by JS before submit --}}
            <div id="form-fields"></div>
            </form>
        </div>
    </div>

    {{-- Info panel --}}
    <div class="space-y-4">
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm p-5">
            <h3 class="font-semibold text-gray-900 dark:text-white text-sm mb-3">Tab Guide</h3>
            <dl class="space-y-3 text-xs">
                <div>
                    <dt class="font-semibold text-gray-700 dark:text-gray-300">Following</dt>
                    <dd class="text-gray-400 mt-0.5">Questions filed under Topics the visitor follows. Only shown to signed-in users regardless of this setting.</dd>
                </div>
                <div>
                    <dt class="font-semibold text-gray-700 dark:text-gray-300">Newest, Top, Trending</dt>
                    <dd class="text-gray-400 mt-0.5">Top/Trending also get a Today/Week/Month/All-time window selector on the page itself.</dd>
                </div>
                <div>
                    <dt class="font-semibold text-gray-700 dark:text-gray-300">Hot</dt>
                    <dd class="text-gray-400 mt-0.5">Gravity-decay ranking (like Hacker News) — rewards fast-rising questions, not just old high-vote ones.</dd>
                </div>
                <div>
                    <dt class="font-semibold text-gray-700 dark:text-gray-300">Must Read, Unanswered</dt>
                    <dd class="text-gray-400 mt-0.5">Most-answered first, and zero-answer questions, respectively.</dd>
                </div>
            </dl>
        </div>

        <div class="bg-blue-50 dark:bg-blue-900/20 border border-blue-200 dark:border-blue-800 rounded-xl p-4">
            <p class="text-xs text-blue-700 dark:text-blue-300 font-medium mb-1">Sidebar widgets</p>
            <p class="text-xs text-blue-600 dark:text-blue-400">The Questions sidebar isn't configured here — it uses the same <a href="/admin/widgets" class="underline">Widgets</a> admin as every other hub, under the <code class="bg-blue-100 dark:bg-blue-900/40 px-1 rounded">question_sidebar</code> position.</p>
        </div>

        <a href="/questions" target="_blank"
            class="flex items-center gap-2 px-4 py-3 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm text-sm text-gray-600 dark:text-gray-300 hover:text-brand-600 dark:hover:text-brand-200 transition-colors">
            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
            Preview Questions
        </a>
    </div>

</div>

<script>
document.querySelectorAll('.toggle-checkbox').forEach(cb => {
    cb.addEventListener('change', function() {
        const row = this.closest('.tab-row');
        const track = this.parentElement.querySelector('.toggle-track');
        const thumb = this.parentElement.querySelector('.toggle-thumb');
        row.dataset.enabled = this.checked ? '1' : '0';
        track.classList.toggle('bg-brand-500', this.checked);
        track.classList.toggle('bg-gray-200', !this.checked);
        track.classList.toggle('dark:bg-gray-600', !this.checked);
        thumb.classList.toggle('translate-x-5', this.checked);
        thumb.classList.toggle('translate-x-0', !this.checked);
    });
});

const list = document.getElementById('tabs-list');
let dragging = null;

list.querySelectorAll('.tab-row').forEach(row => {
    row.setAttribute('draggable', true);
    row.addEventListener('dragstart', e => {
        dragging = row;
        row.style.opacity = '0.4';
        e.dataTransfer.effectAllowed = 'move';
    });
    row.addEventListener('dragend', () => {
        dragging = null;
        row.style.opacity = '';
        list.querySelectorAll('.tab-row').forEach(r => r.classList.remove('border-t-2', 'border-brand-500'));
    });
    row.addEventListener('dragover', e => {
        e.preventDefault();
        if (row === dragging) return;
        e.dataTransfer.dropEffect = 'move';
        list.querySelectorAll('.tab-row').forEach(r => r.classList.remove('border-t-2', 'border-brand-500'));
        row.classList.add('border-t-2', 'border-brand-500');
    });
    row.addEventListener('drop', e => {
        e.preventDefault();
        if (row !== dragging) {
            list.insertBefore(dragging, row);
        }
        list.querySelectorAll('.tab-row').forEach(r => r.classList.remove('border-t-2', 'border-brand-500'));
    });
});

document.getElementById('questions-layout-form').addEventListener('submit', function() {
    const btn = document.getElementById('save-btn');
    const spinner = document.getElementById('save-spinner');
    if (btn) btn.disabled = true;
    if (spinner) spinner.classList.remove('hidden');

    const container = document.getElementById('form-fields');
    container.innerHTML = '';
    list.querySelectorAll('.tab-row').forEach((row, i) => {
        const key     = row.dataset.key;
        const label   = row.dataset.label;
        const enabled = row.dataset.enabled === '1' ? '1' : '0';
        const mk = (n, v) => {
            const f = document.createElement('input');
            f.type = 'hidden'; f.name = n; f.value = v;
            container.appendChild(f);
        };
        mk(`tabs[${i}][key]`,     key);
        mk(`tabs[${i}][label]`,   label);
        mk(`tabs[${i}][enabled]`, enabled);
    });
});
</script>

@endsection
