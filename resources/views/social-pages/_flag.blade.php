@if($page->country_code && config('countries.' . $page->country_code))
<img src="/flags/{{ $page->country_code }}.svg" width="21" height="16" loading="lazy" class="inline-block h-3.5 w-auto rounded-sm align-middle" alt="{{ config('countries.' . $page->country_code) }} flag" title="{{ config('countries.' . $page->country_code) }}">
@endif
