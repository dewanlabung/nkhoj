<x-email-layout>
  <h1 class="title">Reset your password</h1>
  <p class="body-text">Hi {{ $user->name }},</p>
  <p class="body-text">Someone asked to reset the password for your {{ config('app.name') }} account. The link works for <strong>1 hour</strong>.</p>
  <div class="btn-wrap"><a href="{{ $resetUrl }}" class="btn">Choose a new password</a></div>
  <p class="body-text">If this was not you, ignore this email. Your password stays the same.</p>
  <p class="note">Button not working? Paste this link into your browser:<br><a href="{{ $resetUrl }}">{{ $resetUrl }}</a></p>
</x-email-layout>
