@extends('layouts.admin')
@section('title', 'Reactions')

@section('content')

@if(session('success'))
<div class="bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-700 text-green-700 dark:text-green-400 rounded-xl px-4 py-3 text-sm mb-5">{{ session('success') }}</div>
@endif
@if($errors->any())
<div class="bg-red-50 dark:bg-red-900/20 border border-red-200 dark:border-red-700 text-red-700 dark:text-red-400 rounded-xl px-4 py-3 text-sm mb-5">
    @foreach($errors->all() as $e)<p>{{ $e }}</p>@endforeach
</div>
@endif

<div x-data="{
        editId: null, editKey: '', editLabelEn: '', editLabelNe: '', editEmoji: '', editOrder: 0,
        openEdit(r) { this.editId = r.id; this.editKey = r.key; this.editLabelEn = r.label_en; this.editLabelNe = r.label_ne; this.editEmoji = r.emoji; this.editOrder = r.sort_order; }
     }" class="grid grid-cols-1 lg:grid-cols-3 gap-6">

    {{-- Add reaction form --}}
    <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700">
            <h3 class="font-bold text-gray-900 dark:text-white text-sm">Add Reaction</h3>
            <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">Shown on every post and comment, in Order</p>
        </div>
        <form method="POST" action="/admin/reactions" class="p-5 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Key</label>
                <input type="text" name="key" value="{{ old('key') }}" placeholder="e.g. clap" pattern="[A-Za-z0-9_-]+" required
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
                <p class="text-xs text-gray-400 mt-1">Stable identifier stored with each reaction. Letters, numbers, - and _ only; can't change later.</p>
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Emoji</label>
                <input type="text" name="emoji" value="{{ old('emoji') }}" placeholder="e.g. 👏" required
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Label (English)</label>
                <input type="text" name="label_en" value="{{ old('label_en') }}" placeholder="e.g. Clap" required
                    class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm focus:outline-none focus:border-brand-500">
            </div>
            <div>
                <label class="block text-xs font-semibold text-gray-500 dark:text-gray-400 mb-1.5 uppercase tracking-wide">Label (Nepali, optional)</label>
                <input type="text" name="label_ne" value="{{ old('label_ne') }}" placeholder="e.g. ताली" class="w-full border border-gray-300 dark:border-gray-600 bg-white dark:bg-gray-700 text-gray-900 dark:text-white rounded-lg px-3 py-2.5 text-sm font-nepali focus:outline-none focus:border-brand-500">
            </div>
            <button type="submit" class="w-full bg-brand-500 hover:bg-brand-600 text-white text-sm font-semibold py-2.5 rounded-lg transition-colors">
                Add Reaction
            </button>
        </form>
    </div>

    {{-- Reaction list --}}
    <div class="lg:col-span-2 bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 shadow-sm overflow-hidden">
        <div class="px-5 py-4 border-b border-gray-100 dark:border-gray-700 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-gray-900 dark:text-white text-sm">All Reactions</h3>
                <p class="text-xs text-gray-400 dark:text-gray-500 mt-0.5">{{ $reactions->count() }} total · {{ $reactions->where('is_active', true)->count() }} enabled</p>
            </div>
        </div>
        <div class="divide-y divide-gray-50 dark:divide-gray-700/50">
            @forelse($reactions as $r)
            <div class="px-5 py-3 flex items-center gap-3 hover:bg-gray-50 dark:hover:bg-gray-700/30 transition-colors">
                <span class="text-xl w-8 text-center flex-shrink-0">{{ $r->emoji }}</span>
                <div class="flex-1 min-w-0">
                    <p class="font-semibold text-sm text-gray-900 dark:text-white truncate">{{ $r->label_en }}@if($r->label_ne) <span class="text-gray-400 font-normal font-nepali">· {{ $r->label_ne }}</span>@endif</p>
                    <p class="text-xs text-gray-400 dark:text-gray-500 font-mono">{{ $r->key }} · order {{ $r->sort_order }}</p>
                </div>
                <div class="flex items-center gap-2 flex-shrink-0">
                    @if($r->is_active)
                        <span class="px-2 py-0.5 bg-green-100 dark:bg-green-900/30 text-green-700 dark:text-green-400 text-xs font-semibold rounded-full">Enabled</span>
                    @else
                        <span class="px-2 py-0.5 bg-gray-100 dark:bg-gray-700 text-gray-500 dark:text-gray-400 text-xs font-semibold rounded-full">Disabled</span>
                    @endif

                    <button type="button" @click="openEdit({{ json_encode($r->only(['id', 'key', 'label_en', 'label_ne', 'emoji', 'sort_order'])) }})"
                        class="p-1.5 rounded-lg bg-blue-50 dark:bg-blue-900/20 text-blue-600 hover:bg-blue-100 dark:hover:bg-blue-900/40 transition" title="Edit">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                    </button>

                    {{-- Toggle --}}
                    <form method="POST" action="/admin/reactions/{{ $r->id }}/toggle">
                        @csrf
                        <button type="submit"
                            class="p-1.5 rounded-lg transition {{ $r->is_active ? 'bg-green-50 dark:bg-green-900/20 text-green-600 hover:bg-green-100 dark:hover:bg-green-900/40' : 'bg-gray-100 dark:bg-gray-700 text-gray-500 hover:bg-gray-200 dark:hover:bg-gray-600' }}"
                            title="{{ $r->is_active ? 'Disable' : 'Enable' }}">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                @if($r->is_active)
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21"/>
                                @else
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/>
                                @endif
                            </svg>
                        </button>
                    </form>

                    {{-- Delete --}}
                    <form method="POST" action="/admin/reactions/{{ $r->id }}"
                          onsubmit="return confirm('Delete this reaction? People who already used it keep their reaction, shown with no label.')">
                        @csrf @method('DELETE')
                        <button type="submit" class="p-1.5 rounded-lg bg-red-50 dark:bg-red-900/20 text-red-500 hover:bg-red-100 dark:hover:bg-red-900/40 transition">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        </button>
                    </form>
                </div>
            </div>
            @empty
            <div class="px-5 py-10 text-center text-gray-400 dark:text-gray-500 text-sm">No reactions yet. Add one on the left.</div>
            @endforelse
        </div>
    </div>

    {{-- Edit modal --}}
    <div x-show="editId !== null" x-cloak
         class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 backdrop-blur-sm"
         @keydown.escape.window="editId=null">
        <div class="bg-white dark:bg-gray-800 rounded-2xl shadow-xl p-6 w-full max-w-sm mx-4" @click.stop>
            <h3 class="font-bold text-gray-900 dark:text-white mb-4 text-lg">Edit Reaction</h3>
            <form method="POST" :action="`/admin/reactions/${editId}`">
                @csrf @method('PATCH')
                <div class="space-y-3">
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Key</label>
                        <input type="text" name="key" x-model="editKey" required pattern="[A-Za-z0-9_-]+"
                               class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Emoji</label>
                        <input type="text" name="emoji" x-model="editEmoji" required
                               class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Label (English)</label>
                        <input type="text" name="label_en" x-model="editLabelEn" required
                               class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Label (Nepali)</label>
                        <input type="text" name="label_ne" x-model="editLabelNe"
                               class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm font-nepali focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-gray-600 dark:text-gray-400 mb-1">Order</label>
                        <input type="number" name="sort_order" x-model="editOrder" min="0"
                               class="w-full border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white rounded-lg px-3 py-2 text-sm focus:ring-2 focus:ring-brand-300 focus:border-brand-400 outline-none">
                    </div>
                </div>
                <div class="flex gap-2 justify-end mt-5">
                    <button type="button" @click="editId=null"
                            class="px-4 py-2 text-sm text-gray-600 dark:text-gray-300 border border-gray-200 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-700">Cancel</button>
                    <button type="submit"
                            class="px-5 py-2 text-sm bg-brand-500 text-white font-semibold rounded-lg hover:bg-brand-600">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
</div>

@endsection
