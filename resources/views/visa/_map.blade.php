{{-- The visa road from top to bottom. Tapping a stop opens what belongs to that visa. --}}
@php
    ['nodes' => $stops, 'clash' => $clash] = app(\App\Domains\Visa\Services\VisaProgress::class)->road($profile, $timeline);
    $stops = collect($stops)->where('code', '!=', '✈')->values();
    $open = $stops->search(fn ($s) => $s['state'] === 'now');
    $dot = ['done' => 'bg-brand-500', 'now' => 'bg-white dark:bg-gray-800 border-[6px] border-brand-500', 'next' => 'border-2 border-dashed border-brand-500', 'plan' => 'bg-gray-300 dark:bg-gray-600', 'goal' => 'bg-amber-500'];
    $word = ['done' => 'पूरा', 'now' => 'अहिले', 'next' => 'अर्को', 'plan' => 'योजना', 'goal' => 'लक्ष्य'];
    $known = $types->pluck('code')->flip();
    // "E-7-4R" and "E-7-4" are the same test and the same articles.
    $base = fn (string $code) => preg_replace('/R$/', '', str_replace('-R', '', $code));
@endphp
<section class="{{ $card }} min-w-0">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">यात्रा नक्सा</h2>
        <button type="button" onclick="visaOpen('goal')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ लक्ष्य सेट</button>
    </div>
    @if($stops->isEmpty())
        <p class="mt-3 text-sm text-gray-500">“लक्ष्य सेट” थिचेर आफ्ना भिसा चरण र लक्ष्य राख्नुहोस्।</p>
    @endif
    <ol class="mt-3">
        @foreach($stops as $i => $stop)
        @php
            $plan = collect($plans)->first(fn ($p) => $p['code'] === $stop['code'] && in_array($stop['state'], ['next', 'goal', 'plan'], true));
            $tests = $quizzes->filter(fn ($q) => $q->slug !== 'profile' && $q->visa_code && $base($q->visa_code) === $base($stop['code']));
            $articles = collect($guide['posts'] ?? [])->filter(fn ($p) => \Illuminate\Support\Str::contains($p->title, $stop['code']))->take(2);
        @endphp
        <li class="relative flex gap-3 pb-3">
            @unless($loop->last)<span class="absolute left-[11px] top-7 bottom-0 w-0.5 bg-gray-200 dark:bg-gray-700" aria-hidden="true"></span>@endunless
            <span class="relative mt-3 w-6 h-6 shrink-0 rounded-full {{ $dot[$stop['state']] }}" aria-hidden="true"></span>
            <details class="flex-1 min-w-0 rounded-xl border p-3 {{ $stop['state'] === 'now' ? 'border-brand-500' : 'border-gray-200 dark:border-gray-700' }}" @if($i === $open) open @endif>
                <summary class="cursor-pointer flex justify-between gap-2"><strong class="text-gray-900 dark:text-white">{{ $stop['code'] }}</strong><span class="text-xs text-gray-500 text-right">{{ $stop['when'] }} · {{ $word[$stop['state']] }}</span></summary>
                <div class="mt-2 text-sm text-gray-700 dark:text-gray-200 space-y-2">
                    @if($stop['state'] === 'now' && $visa)<p>भिसा {{ $visa['expired'] ? 'को म्याद सकियो' : 'सकिन ' . $visa['left'] . ' दिन बाँकी' }}</p>
                    @elseif($stop['state'] === 'goal' || $stop['state'] === 'next')<p class="text-gray-500">{{ $stop['note'] }}</p>@endif
                    @if($plan && $plan['bars'])@include('visa._bars', ['bars' => $plan['bars']])@endif
                    @if($plan && $plan['notes'])<ul class="list-disc pl-5 text-xs">@foreach($plan['notes'] as $note)<li>{{ $note }}</li>@endforeach</ul>@endif
                    <div class="flex flex-wrap gap-2">
                        @if($known->has($stop['code']))<a href="/visa/{{ $stop['code'] }}" class="px-3 py-1.5 rounded-full bg-brand-500/10 text-brand-600 text-xs font-semibold">भिसा विवरण</a>@endif
                        @foreach($tests as $test)<a href="/visa/test/{{ $test->slug }}" class="px-3 py-1.5 rounded-full bg-brand-500/10 text-brand-600 text-xs font-semibold">अंक परीक्षण</a>@endforeach
                    </div>
                    @foreach($articles as $post)<a href="/posts/{{ $post->slug }}" class="block text-brand-600">📄 {{ $post->title }}</a>@endforeach
                </div>
            </details>
        </li>
        @endforeach
    </ol>
    @if($clash)<p class="text-xs font-semibold text-red-600">⚠ अर्को कदम र योजनाको मिति मिलेन। <button type="button" @click="go('journey')" class="underline">योजनामा हेर्ने</button></p>
    @elseif(collect($timeline['stages'])->pluck('gap')->filter()->isNotEmpty() || ($timeline['goal']['gap'] ?? null))<p class="text-xs font-semibold text-red-600">⚠ यात्रामा भिसा नराखिएको समय छ। <button type="button" @click="go('journey')" class="underline">योजनामा हेर्ने</button></p>@endif
    <p class="mt-1 text-xs text-gray-400">मिति तपाईंको योजना हो, कानुनी ग्यारेन्टी होइन।</p>
</section>
