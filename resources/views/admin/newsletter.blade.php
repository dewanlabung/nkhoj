@extends('layouts.admin')
@section('title', 'Newsletter')

@section('content')
<div x-data="{ tab: '{{ $tab }}' }" class="space-y-6">
    {{-- Tab Navigation --}}
    <div class="flex flex-wrap gap-2 border-b border-gray-200">
        <button @click="tab = 'subscribers'" :class="tab === 'subscribers' ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-600'"
            class="px-4 py-3 font-medium transition-colors">
            Subscribers
        </button>
        <a href="/admin/newsletter/campaigns" class="px-4 py-3 font-medium text-gray-600 whitespace-nowrap">Send Newsletter</a>
        <button @click="tab = 'templates'" :class="tab === 'templates' ? 'border-b-2 border-brand-500 text-brand-600' : 'text-gray-600'"
            class="px-4 py-3 font-medium transition-colors">
            Templates
        </button>
    </div>

    {{-- Stats --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 text-center">
            <div class="text-2xl font-black text-gray-900">{{ $totalSubscribers }}</div>
            <div class="text-xs text-gray-400 mt-0.5">Total Subscribers</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 text-center">
            <div class="text-2xl font-black text-green-600">{{ $activeSubscribers }}</div>
            <div class="text-xs text-gray-400 mt-0.5">Active</div>
        </div>
        <div class="bg-white rounded-xl border border-gray-100 shadow-sm p-4 text-center">
            <div class="text-2xl font-black text-blue-600">{{ count($templates) }}</div>
            <div class="text-xs text-gray-400 mt-0.5">Templates</div>
        </div>
    </div>

    {{-- Subscribers Tab --}}
    <div x-show="tab === 'subscribers'" class="space-y-4">
        <div class="flex justify-between items-center">
            <h2 class="text-xl font-bold text-gray-900">Subscribers</h2>
            <a href="/admin/newsletter/export" class="px-3 py-2 bg-gray-100 hover:bg-gray-200 text-gray-700 text-sm font-semibold rounded-lg transition-colors">
                📥 Download CSV
            </a>
        </div>

        <div class="bg-white rounded-xl border border-gray-100 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead class="bg-gray-50 border-b border-gray-100">
                        <tr>
                            <th class="text-left px-5 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Email</th>
                            <th class="text-left px-5 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Name</th>
                            <th class="text-left px-5 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Subscribed</th>
                            <th class="text-left px-5 py-3 font-semibold text-gray-600 text-xs uppercase tracking-wide">Status</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50">
                        @forelse($subscribers as $sub)
                        <tr class="hover:bg-gray-50 transition-colors">
                            <td class="px-5 py-3 font-medium text-gray-800">{{ $sub->email }}</td>
                            <td class="px-5 py-3 text-gray-500">{{ $sub->name ?? '—' }}</td>
                            <td class="px-5 py-3 text-gray-400 text-xs">{{ $sub->created_at->format('d M Y') }}</td>
                            <td class="px-5 py-3">
                                @if($sub->is_active)
                                <span class="text-[10px] font-semibold bg-green-50 text-green-700 px-2 py-1 rounded-full">Active</span>
                                @else
                                <span class="text-[10px] font-semibold bg-gray-100 text-gray-500 px-2 py-1 rounded-full">Unsubscribed</span>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <form method="POST" action="/admin/newsletter/{{ $sub->id }}" onsubmit="return confirm('Remove subscriber?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button class="text-xs text-red-400 hover:text-red-600">Remove</button>
                                </form>
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="text-center py-12 text-gray-400">
                                <p class="text-3xl mb-2">📧</p>
                                <p>No subscribers yet.</p>
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="px-5 py-3 border-t border-gray-50">{{ $subscribers->links() }}</div>
        </div>
    </div>

    {{-- Templates Tab --}}
    <div x-show="tab === 'templates'" class="space-y-4">
        <div class="flex flex-wrap justify-between items-center gap-3">
            <h2 class="text-xl font-bold text-gray-900 dark:text-white">Email Templates</h2>
            <a href="/admin/newsletter/templates/create" class="rounded-lg bg-gray-900 dark:bg-white px-4 py-2 text-sm font-semibold text-white dark:text-gray-900">+ New Template</a>
        </div>

        @if($templates->isEmpty())
        <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-100 dark:border-gray-700 p-12 text-center text-gray-500">No templates yet. Create one to get started.</div>
        @else
        <div class="grid grid-cols-1 md:grid-cols-2 2xl:grid-cols-3 gap-4">
            @foreach($templates as $template)
            <div class="bg-white dark:bg-gray-800 rounded-xl border border-gray-200 dark:border-gray-700 overflow-hidden">
                {{-- Half-size picture of the email. The sandbox stops anything in it from running. --}}
                <div class="relative overflow-hidden border-b border-gray-200 dark:border-gray-700 bg-gray-100" style="height:300px">
                    <iframe sandbox="" tabindex="-1" title="Preview of {{ $template->name }}" srcdoc="{{ $previews[$template->id] }}"
                        style="position:absolute;top:0;left:0;width:200%;height:600px;border:0;transform:scale(.5);transform-origin:0 0;pointer-events:none"></iframe>
                </div>
                <div class="p-4">
                    <div class="flex items-start justify-between gap-2">
                        <h3 class="font-semibold text-gray-900 dark:text-white">{{ $template->name }}</h3>
                        @if($template->is_default)<span class="text-xs font-semibold bg-blue-50 text-blue-700 px-2 py-0.5 rounded-full">Default</span>@endif
                    </div>
                    <p class="text-sm text-gray-500 mt-1">{{ $template->subject }}</p>
                    <div class="flex flex-wrap items-center gap-3 mt-3 text-sm">
                        <a href="/admin/newsletter/campaigns?template={{ $template->id }}" class="rounded-lg bg-gray-900 dark:bg-white px-3 py-1.5 font-semibold text-white dark:text-gray-900">Use</a>
                        <a href="/admin/newsletter/templates/{{ $template->id }}/edit" class="text-gray-700 dark:text-gray-200 hover:underline">Edit</a>
                        <form method="POST" action="/admin/newsletter/templates/{{ $template->id }}" onsubmit="return confirm('Delete this template?')" class="inline">
                            @csrf @method('DELETE')<button class="text-rose-600 hover:underline">Delete</button>
                        </form>
                    </div>
                </div>
            </div>
            @endforeach
        </div>
        @endif
    </div>
</div>
@endsection
