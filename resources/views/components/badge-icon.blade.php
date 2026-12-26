@props(['badge', 'size' => 32, 'level' => 0])
@php
$_name = trim($badge->name . ' ' . $badge->levelName($level));
$_c = $badge->levelColor($level);
$_c2 = $badge->color2 ?: $_c;
$_finish = $badge->finish ?: 'solid';
$_path = \App\Models\Core\Badge::SHAPES[$badge->shape ?: 'circle'] ?? '';
$_id = 'bg' . uniqid();
$_fill = ['solid' => $_c, 'soft' => $_c, 'outline' => 'none', 'gradient' => "url(#$_id)"][$_finish] ?? $_c;
$_ink = $_path && in_array($_finish, ['solid', 'gradient']) ? '#ffffff' : $_c;
[$_at, $_w] = $_path ? [8, 16] : [2, 28];
$_icon = \App\Http\Controllers\BadgeController::icons()[$badge->icon ?: 'star'] ?? '';
$_icon = str_replace('<svg ', '<svg x="' . $_at . '" y="' . $_at . '" width="' . $_w . '" height="' . $_w . '" ', $_icon);
@endphp
@if($badge->imageUrl())
<img src="{{ $badge->imageUrl() }}" width="{{ $size }}" height="{{ $size }}" alt="{{ $_name }}" title="{{ $_name }}" loading="lazy" {{ $attributes->merge(['class' => 'inline-block object-contain flex-shrink-0']) }} style="width:{{ $size }}px;height:{{ $size }}px">
@else
<svg width="{{ $size }}" height="{{ $size }}" viewBox="0 0 32 32" role="img" aria-label="{{ $_name }}" {{ $attributes->merge(['class' => 'inline-block flex-shrink-0']) }} style="color:{{ $_ink }}">
    <title>{{ $_name }}</title>
    @if($_finish === 'gradient')<defs><linearGradient id="{{ $_id }}" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="{{ $_c }}"/><stop offset="1" stop-color="{{ $_c2 }}"/></linearGradient></defs>@endif
    @if($_path)<path d="{{ $_path }}" fill="{{ $_fill }}" @if($_finish === 'soft') fill-opacity="0.18" @endif @if($_finish === 'outline') stroke="{{ $_c }}" stroke-width="2" @endif />@endif
    {!! $_icon !!}
</svg>
@endif
