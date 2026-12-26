<x-email-layout>
  <h1 class="title">New sign-in to your account</h1>
  <p class="body-text">Hi {{ $user->name }},</p>
  <p class="body-text">Your {{ config('app.name') }} account was just signed in to from an address we have not seen before.</p>
  <table class="facts" role="presentation">
    <tr><td>IP address</td><td>{{ $ip }}</td></tr>
    <tr><td>Browser</td><td>{{ $device }}</td></tr>
    <tr><td>Time</td><td>{{ $time }}</td></tr>
  </table>
  <p class="body-text">If this was you, there is nothing to do.</p>
  <p class="body-text"><strong>If it was not you, change your password now.</strong></p>
  <div class="btn-wrap"><a href="{{ url('/account/security') }}" class="btn">Secure my account</a></div>
</x-email-layout>
