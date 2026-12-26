<x-email-layout>
  <x-slot:footer>यो इमेल स्वचालित रूपमा पठाइएको हो। जवाफ नगर्नुहोस्।</x-slot:footer>
  <p class="body-text">नमस्ते {{ $user->name }},</p>
  <p class="body-text">{{ $body }}</p>
  @if($url)
    <div class="btn-wrap"><a href="{{ url($url) }}" class="btn">{{ $action ?? __('View') }}</a></div>
  @endif
</x-email-layout>
