@extends('layouts.admin')
@section('title', 'Tags')

@section('content')
@php
    $card = 'bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700';
    $field = 'rounded-lg border border-gray-300 dark:border-gray-600 bg-transparent px-3 py-2 text-sm text-gray-900 dark:text-white';
    $rows = $tags->map(fn ($t) => ['id' => $t->id, 'name_en' => $t->name_en, 'name_ne' => $t->name_ne ?? '', 'slug' => $t->slug, 'uses' => $t->uses]);
@endphp
<div class="space-y-4" x-data="{
    tags: {{ \Illuminate\Support\Js::from($rows) }},
    search: '', sort: 'new', perPage: 20, page: 1, selected: [], showAdd: false, edit: null,
    get filtered() {
        const q = this.search.toLowerCase();
        let list = this.tags.filter(t => !q || t.name_en.toLowerCase().includes(q) || t.name_ne.includes(q) || t.slug.includes(q));
        if (this.sort === 'unused') list = list.filter(t => t.uses === 0);
        if (this.sort === 'used') list = [...list].sort((a, b) => b.uses - a.uses);
        if (this.sort === 'name') list = [...list].sort((a, b) => a.name_en.localeCompare(b.name_en));
        return list;
    },
    get pages() { return Math.max(1, Math.ceil(this.filtered.length / this.perPage)); },
    get shown() { return this.filtered.slice((this.page - 1) * this.perPage, this.page * this.perPage); },
    get allTicked() { return this.shown.length > 0 && this.shown.every(t => this.selected.includes(t.id)); },
    toggleAll(e) { this.selected = e.target.checked ? this.shown.map(t => t.id) : []; },
}" x-init="$watch('search', () => { page = 1; selected = [] }); $watch('sort', () => { page = 1; selected = [] }); $watch('perPage', () => { page = 1; selected = [] })">

    @if($errors->any())<p role="alert" class="bg-red-50 text-red-700 rounded-lg px-4 py-3 text-sm">{{ $errors->first() }}</p>@endif

    @include('admin.partials.tag-trends', ['base' => '/admin/tags'])

    <div class="{{ $card }}">
        <div class="flex flex-wrap items-center gap-2 p-3 border-b border-gray-100 dark:border-gray-700">
            <input type="search" x-model="search" placeholder="Search tags" aria-label="Search tags" class="{{ $field }} flex-1 min-w-0">
            <button type="button" @click="showAdd = !showAdd" class="px-4 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Add tag</button>
            <div class="flex gap-2 w-full sm:w-auto">
                <select x-model="sort" aria-label="Order" class="{{ $field }} flex-1 dark:bg-gray-800">
                    <option value="new">Newest</option>
                    <option value="used">Most used</option>
                    <option value="name">Name A–Z</option>
                    <option value="unused">Unused only</option>
                </select>
                <select x-model.number="perPage" aria-label="Rows per page" class="{{ $field }} pr-8 dark:bg-gray-800">
                    <option value="20">20</option>
                    <option value="50">50</option>
                    <option value="100">100</option>
                </select>
            </div>
        </div>

        <form x-show="showAdd" x-cloak method="POST" action="/admin/tags" class="flex flex-wrap gap-2 p-3 border-b border-gray-100 dark:border-gray-700">
            @csrf
            <input type="text" name="name_en" required maxlength="100" placeholder="Name (English)" class="{{ $field }} flex-1 min-w-0">
            <input type="text" name="name_ne" maxlength="100" placeholder="Name (Nepali)" class="{{ $field }} flex-1 min-w-0">
            <input type="text" name="slug" maxlength="100" placeholder="Slug (optional)" class="{{ $field }} flex-1 min-w-0">
            <button class="px-5 py-2 rounded-lg bg-indigo-600 text-white text-sm font-semibold">Save</button>
        </form>

        <form x-show="selected.length" x-cloak method="POST" action="/admin/tags/bulk-delete"
              @submit="confirm('Delete ' + selected.length + ' selected tags? They are also removed from posts and questions.') || $event.preventDefault()"
              class="flex items-center gap-3 px-3 py-2 bg-red-50 dark:bg-red-900/30 border-b border-gray-100 dark:border-gray-700 text-sm">
            @csrf
            <template x-for="id in selected" :key="id"><input type="hidden" name="ids[]" :value="id"></template>
            <span class="text-red-700 dark:text-red-300 font-semibold" x-text="selected.length + ' selected'"></span>
            <button class="ml-auto px-4 py-1.5 rounded-lg bg-red-600 text-white font-semibold">Delete selected</button>
        </form>

        <table class="w-full text-sm text-gray-700 dark:text-gray-200">
            <thead class="text-xs uppercase text-gray-500 border-b border-gray-100 dark:border-gray-700">
                <tr>
                    <th class="p-3 w-10"><input type="checkbox" aria-label="Tick all" :checked="allTicked" @change="toggleAll($event)" class="rounded border-gray-300"></th>
                    <th class="p-3 text-left">Tag</th>
                    <th class="p-3 text-left hidden md:table-cell">Language</th>
                    <th class="p-3 text-right">Uses</th>
                    <th class="p-3 text-right">Actions</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                <template x-for="tag in shown" :key="tag.id">
                    <tr>
                        <td class="p-3"><input type="checkbox" :value="tag.id" x-model.number="selected" :aria-label="'Tick ' + tag.name_en" class="rounded border-gray-300"></td>
                        <td class="p-3 break-all">
                            <a :href="'/tag/' + tag.slug" target="_blank" class="font-semibold text-indigo-600" x-text="tag.name_en"></a>
                            <span class="block text-xs text-gray-400" x-show="tag.name_ne && tag.name_ne !== tag.name_en" x-text="tag.name_ne"></span>
                        </td>
                        <td class="p-3 text-gray-500 hidden md:table-cell" x-text="tag.name_ne && tag.name_ne !== tag.name_en ? 'English / Nepali' : 'English'"></td>
                        <td class="p-3 text-right" x-text="tag.uses"></td>
                        <td class="p-3">
                            <div class="flex justify-end gap-1 text-xs font-semibold">
                                <button type="button" @click="edit = { ...tag }" class="px-3 py-2 rounded-lg border border-gray-200 dark:border-gray-600">Edit</button>
                                <form method="POST" :action="'/admin/tags/' + tag.id"
                                      @submit="confirm('Delete ' + tag.name_en + '? It is used ' + tag.uses + ' times.') || $event.preventDefault()">
                                    @csrf @method('DELETE')
                                    <button class="px-3 py-2 rounded-lg border border-red-200 dark:border-red-800 text-red-600">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                </template>
                <tr x-show="!filtered.length"><td colspan="5" class="p-8 text-center text-gray-400">No tags found.</td></tr>
            </tbody>
        </table>

        <div class="flex items-center justify-between gap-2 p-3 text-xs text-gray-500 border-t border-gray-100 dark:border-gray-700">
            <span x-text="filtered.length + ' tags'"></span>
            <div class="flex items-center gap-2">
                <button type="button" @click="page--; selected = []" :disabled="page <= 1" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 disabled:opacity-40">Previous</button>
                <span x-text="page + ' / ' + pages"></span>
                <button type="button" @click="page++; selected = []" :disabled="page >= pages" class="px-3 py-1.5 rounded-lg border border-gray-200 dark:border-gray-600 disabled:opacity-40">Next</button>
            </div>
        </div>
    </div>

    @include('admin.partials.tag-edit', ['action' => '/admin/tags'])
</div>
@endsection
