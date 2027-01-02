{{-- Admin > Ads. The code is written by an admin and printed as it is. While the cookie banner is on,
     it waits in a template until the visitor presses "Accept all" (partials/cookie-consent). --}}
@php $_adsWait = \App\Support\CookieConsent::forLocale(app()->getLocale()) !== null; @endphp
@foreach(\App\Models\Configuration\AdZone::where('position', $position)->where('is_active', true)->orderBy('id')->get() as $_ad)
<div class="ad-zone my-4 max-w-full overflow-x-auto" data-ad-position="{{ $position }}">@if($_adsWait)<template data-consent-ad>{!! $_ad->code !!}</template>@else{!! $_ad->code !!}@endif</div>
@endforeach
