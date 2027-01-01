{{-- Admin > Widgets, for places that have no column of their own. --}}
@php $_zone = \App\Models\Core\Widget::forPosition($position); @endphp
@if($_zone->isNotEmpty())
@php $_zoneData = \App\Models\Core\Widget::dataFor($_zone); @endphp
<div class="space-y-4 my-4">
    @foreach($_zone as $_widget)
        @include('partials._widget', ['widget' => $_widget, 'data' => $_zoneData])
    @endforeach
</div>
@endif
