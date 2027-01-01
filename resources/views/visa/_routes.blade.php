{{-- The usual routes, typed by the admin. Each code links to its page when there is one. --}}
@php
    $known = \App\Domains\Visa\Models\VisaType::where('is_active', true)->pluck('code')->flip();
    $routes = \App\Domains\Visa\Services\VisaProgress::routes();
@endphp
@if($routes)
<section class="bg-white dark:bg-gray-800 rounded-2xl border border-gray-100 dark:border-gray-700 p-4">
    <h2 class="font-bold text-gray-900 dark:text-white mb-2">मुख्य बाटोहरू</h2>
    @foreach($routes as $route)
    <div class="py-2 border-t border-gray-100 dark:border-gray-700">
        <p class="text-xs font-semibold text-gray-500">{{ $route['label'] }}</p>
        <div class="flex flex-wrap items-center gap-1.5 mt-1">
            @foreach($route['codes'] as $code)
                @if(!$loop->first)<span class="text-gray-400" aria-hidden="true">→</span>@endif
                @if($known->has($code))<a href="/visa/{{ $code }}" class="px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-gray-700 text-sm font-bold text-brand-600">{{ $code }}</a>
                @else<span class="px-2.5 py-1 rounded-lg bg-gray-100 dark:bg-gray-700 text-sm font-bold text-gray-700 dark:text-gray-200">{{ $code }}</span>@endif
            @endforeach
        </div>
    </div>
    @endforeach
    <p class="text-xs text-gray-400 mt-2">यी सामान्य बाटो हुन्। हरेक चरणका शर्त पूरा हुनुपर्छ; आफ्नो लागि मिल्छ कि 1345 मा पक्का गर्नुहोस्।</p>
</section>
@endif
