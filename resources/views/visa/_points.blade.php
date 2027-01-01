@if($portfolio && $portfolio['points'])
<div class="grid grid-cols-2 gap-2">
    @foreach($portfolio['points'] as $p)
    <a href="/visa/test/{{ $p['slug'] }}/result" class="{{ $card }} block min-w-0 text-center">
        <span class="block text-xs text-gray-500">{{ $p['title'] }}</span>
        <span class="text-xl font-bold text-gray-900 dark:text-white">{{ $p['total'] }}<span class="text-sm text-gray-400"> / {{ $p['pass'] ?: $p['max'] }}</span></span>
        @if($p['passed'])<span class="block text-xs font-semibold text-green-600">पुग्यो</span>@endif
    </a>
    @endforeach
</div>
@endif
