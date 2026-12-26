{{-- Banner list. Included from layouts/app.blade.php right after partials.site-header.
     $announcements is shared by AnnouncementServiceProvider (View::composer). --}}
@if(!empty($announcements))
<div id="announcements" class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 pt-4 space-y-2" role="region" aria-label="Announcements">
    @foreach($announcements as $a)
        @php
            $tone = [
                'info'    => 'bg-sky-50 border-sky-200 text-sky-900',
                'success' => 'bg-emerald-50 border-emerald-200 text-emerald-900',
                'warning' => 'bg-amber-50 border-amber-200 text-amber-900',
                'danger'  => 'bg-rose-50 border-rose-200 text-rose-900',
            ][$a->type] ?? 'bg-sky-50 border-sky-200 text-sky-900';
        @endphp
        <div class="announcement flex items-start gap-3 rounded-xl border p-4 shadow-sm {{ $tone }}"
             data-id="{{ $a->id }}" role="status">
            <div class="min-w-0 grow">
                @if($a->title)
                    <p class="font-semibold">{{ $a->title }}</p>
                @endif
                {{-- Plain text, escaped. Never print raw HTML from the admin form. --}}
                <p class="text-sm opacity-90 break-words">
                    {{ $a->message }}
                    @if($a->link_url)
                        <a class="underline font-medium" href="{{ $a->link_url }}" rel="noopener">Read more</a>
                    @endif
                </p>
            </div>
            @if($a->closable)
                <button type="button" class="js-announcement-close shrink-0 rounded-full p-1 opacity-70 hover:opacity-100"
                        aria-label="Close announcement" data-url="{{ url('/announcements/'.$a->id.'/dismiss') }}">
                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            @endif
        </div>
    @endforeach
</div>
@endif
