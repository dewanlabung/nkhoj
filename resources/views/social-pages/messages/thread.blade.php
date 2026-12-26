@extends('layouts.app')
@section('title', $asPage ? 'Inbox — ' . $page->name : 'Message ' . $page->name)

@section('content')
<div class="bg-white dark:bg-gray-800 rounded-2xl shadow-sm border border-gray-100 dark:border-gray-700 overflow-hidden">
    <div class="flex items-center gap-3 px-4 py-3 border-b border-gray-100 dark:border-gray-700">
        <a href="{{ $asPage ? "/pages/{$page->slug}/inbox" : "/pages/{$page->slug}" }}" class="text-gray-500 text-xl px-1" aria-label="Back">←</a>
        <img src="{{ $asPage ? 'https://ui-avatars.com/api/?name=' . urlencode($conversation->user?->name ?? '?') : $page->avatar }}" alt="" class="w-9 h-9 rounded-full object-cover bg-gray-100">
        <div class="min-w-0">
            <p class="font-bold text-sm text-gray-900 dark:text-white truncate">{{ $asPage ? $conversation->user?->name : $page->name }}</p>
            <p class="text-xs text-gray-400 truncate">{{ $asPage ? 'You reply as ' . $page->name : 'Private message to this page' }}</p>
        </div>
    </div>

    <div id="msgs" class="h-[55vh] overflow-y-auto px-4 py-4 space-y-3">
        @include('social-pages.messages._bubbles')
    </div>

    <div class="border-t border-gray-100 dark:border-gray-700 p-3">
        @if($blocked)
            <p class="text-sm text-gray-400 text-center py-2">This page is not accepting messages from you.</p>
        @else
            @error('body')<p class="text-sm text-red-600 mb-2">{{ $message }}</p>@enderror
            <form method="POST" action="{{ $asPage ? "/pages/{$page->slug}/inbox/{$conversation->id}" : "/pages/{$page->slug}/messages" }}" class="flex items-end gap-2">
                @csrf
                <textarea name="body" rows="2" maxlength="2000" required aria-label="Message" placeholder="Write a message…"
                    class="flex-1 min-w-0 rounded-xl border border-gray-200 dark:border-gray-600 dark:bg-gray-700 dark:text-white text-sm px-4 py-2 resize-none focus:outline-none focus:border-blue-500">{{ old('body') }}</textarea>
                <button type="submit" class="bg-blue-600 hover:bg-blue-700 text-white text-sm font-bold px-5 py-2.5 rounded-xl">Send</button>
            </form>
        @endif
    </div>
</div>

@push('scripts')
<script>
(function () {
    const box = document.getElementById('msgs');
    box.scrollTop = box.scrollHeight;
    let last = box.innerHTML.trim();
    setInterval(async () => {
        if (document.hidden) return;
        try {
            const r = await fetch(location.href, { headers: { 'X-Partial': '1' }, redirect: 'error' });
            if (!r.ok) return;
            const html = (await r.text()).trim();
            const count = h => (h.match(/rounded-2xl px-4 py-2/g) || []).length;
            if (count(html) === count(last)) return;
            const atEnd = box.scrollHeight - box.scrollTop - box.clientHeight < 60;
            box.innerHTML = last = html;
            if (atEnd) box.scrollTop = box.scrollHeight;
        } catch (e) {}
    }, 10000);
})();
</script>
@endpush
@endsection
