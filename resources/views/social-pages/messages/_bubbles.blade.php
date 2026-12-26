@forelse($messages as $m)
    @php $own = $asPage ? $m->from_page : !$m->from_page; @endphp
    <div class="flex {{ $own ? 'justify-end' : 'justify-start' }}">
        <div class="max-w-[80%] min-w-0">
            <p class="text-sm whitespace-pre-line break-words rounded-2xl px-4 py-2 {{ $own ? 'bg-blue-600 text-white' : 'bg-gray-100 dark:bg-gray-700 text-gray-900 dark:text-gray-100' }}">{{ $m->body }}</p>
            <p class="text-[11px] text-gray-400 mt-1 {{ $own ? 'text-right' : '' }}">
                {{ $m->from_page ? ($asPage ? $page->name . ' · ' . $m->sender?->name : $page->name) : $m->sender?->name }} · {{ $m->created_at->diffForHumans() }}
            </p>
        </div>
    </div>
@empty
    <p class="text-center text-sm text-gray-400 py-10">No messages yet. Say hello to {{ $page->name }}.</p>
@endforelse
