@if($profile)
<section class="{{ $card }}">
    <div class="flex items-center justify-between gap-2">
        <h2 class="font-bold text-gray-900 dark:text-white">अर्को भिसा र अन्तिम लक्ष्य</h2>
        <button type="button" onclick="visaOpen('goal')" aria-haspopup="dialog" class="px-3 py-1.5 rounded-lg border border-gray-300 dark:border-gray-600 text-sm text-gray-700 dark:text-gray-200">⚙ सेट</button>
    </div>
    @if(!$plans)<p class="mt-3 text-sm text-gray-500">अर्को भिसा र लक्ष्य भिसा छान्नुहोस्, अनि चाहिने कुरा बारमा देखिन्छ।</p>@endif
    <div class="grid md:grid-cols-2 gap-3 mt-3">
        @foreach($plans as $plan)
        <div class="rounded-xl border-2 p-3 {{ $plan['key'] === 'next' ? 'border-brand-500' : 'border-amber-500' }}">
            <p class="text-xs text-gray-500">{{ $plan['key'] === 'next' ? 'अर्को भिसा' : 'अन्तिम लक्ष्य' }}</p>
            <p class="text-lg font-bold text-gray-900 dark:text-white">{{ $plan['code'] }} <span class="text-sm font-normal text-gray-500">{{ $plan['date'] }}</span></p>
            @if($plan['bars'])@include('visa._bars', ['bars' => $plan['bars']])
            @else<p class="text-xs text-gray-500">यो भिसाको नियम अझै छैन। “सेट” थिचेर आफ्नो लक्ष्य अंक राख्नुहोस्।</p>@endif
            @if($plan['notes'])<ul class="mt-2 text-xs text-gray-600 dark:text-gray-300 list-disc pl-4">@foreach(array_slice($plan['notes'], 0, 4) as $note)<li>{{ $note }}</li>@endforeach</ul>@endif
        </div>
        @endforeach
    </div>
    @if($plans)<p class="text-xs text-amber-600 mt-2">⚠ यी अंक आधिकारिक स्रोतसँग जाँच नभएका नियमबाट आएका हुन सक्छन्। आवेदन अघि HiKorea वा 1345 मा पक्का गर्नुहोस्।</p>@endif
</section>
@endif
