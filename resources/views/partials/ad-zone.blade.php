{{-- Admin > Ads. The code is written by an admin and printed as it is. --}}
@foreach(\App\Models\Configuration\AdZone::where('position', $position)->where('is_active', true)->orderBy('id')->get() as $_ad)
<div class="ad-zone my-4 max-w-full overflow-x-auto" data-ad-position="{{ $position }}">{!! $_ad->code !!}</div>
@endforeach
