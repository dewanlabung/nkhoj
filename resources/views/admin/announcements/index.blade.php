@extends('layouts.admin')
@section('title', 'Announcements')
@section('content')
<div class="space-y-6">
    <div class="flex items-center justify-between gap-4">
        <h1 class="text-2xl font-semibold">Announcements</h1>
        <div class="flex gap-2">
            <a href="{{ url('/admin/announcements/settings') }}" class="rounded-lg border px-3 py-2 text-sm">Settings</a>
            <a href="{{ url('/admin/announcements/create') }}" class="rounded-lg bg-indigo-600 px-3 py-2 text-sm text-white">New</a>
        </div>
    </div>

    @if(session('status'))<p class="rounded-lg bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>@endif

    <div class="bg-white dark:bg-gray-800 rounded-xl overflow-x-auto p-4"><table class="w-full text-sm text-gray-700 dark:text-gray-300">
        <thead class="text-left text-gray-500">
            <tr><th class="py-2">Name</th><th>Audience</th><th>Schedule</th><th>Status</th><th></th></tr>
        </thead>
        <tbody>
        @forelse($items as $a)
            <tr class="border-t">
                <td class="py-2"><a class="font-medium" href="{{ url('/admin/announcements/'.$a->id.'/edit') }}">{{ $a->name }}</a></td>
                <td>{{ $a->audience }}</td>
                <td>{{ $a->starts_at->format('d M Y H:i') }} → {{ $a->ends_at->format('d M Y H:i') }}</td>
                <td>{{ ucfirst($a->status()) }}</td>
                <td class="text-right">
                    <form method="POST" action="{{ url('/admin/announcements/'.$a->id) }}" onsubmit="return confirm('Delete this announcement?')">
                        @csrf @method('DELETE')
                        <button class="text-rose-600">Delete</button>
                    </form>
                </td>
            </tr>
        @empty
            <tr><td colspan="5" class="py-6 text-center text-gray-500">No announcements yet.</td></tr>
        @endforelse
        </tbody>
    </table></div>
    {{ $items->links() }}
</div>
@endsection
