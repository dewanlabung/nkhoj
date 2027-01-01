@if($notices->isNotEmpty())
<section class="{{ $card }}">
    <h2 class="font-bold text-gray-900 dark:text-white">📢 भिसा कानुनी अपडेट</h2>
    <ul class="mt-2 divide-y divide-gray-100 dark:divide-gray-700 text-sm">
        @foreach($notices as $n)
        <li class="py-2"><a href="/visa/{{ $n->visa_code }}" class="font-semibold text-brand-600">{{ $n->visa_code }}</a> <span class="text-gray-700 dark:text-gray-200 break-words">{{ $n->source_label }}</span>
            <span class="block text-xs text-gray-400">{{ $n->decided_at?->timezone('Asia/Seoul')->format('Y-m-d') }}@if($n->source_url) · <a href="{{ $n->source_url }}" target="_blank" rel="noopener nofollow" class="underline">आधिकारिक स्रोत</a>@endif</span></li>
        @endforeach
    </ul>
</section>
@endif
