@props(['user'])
@if($user?->countryName())
<img src="/flags/{{ $user->country_code }}.svg" width="27" height="20" {{ $attributes->merge(['class' => 'inline-block h-4 w-auto rounded-sm align-middle']) }} alt="{{ $user->countryName() }} flag" title="{{ $user->countryName() }}">
@endif
