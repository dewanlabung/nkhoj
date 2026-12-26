<x-email-layout>
  <h1 class="title">Activate your account</h1>
  <p class="body-text">Hi {{ $user->name }},</p>
  <p class="body-text">Thanks for joining {{ config('app.name') }}. Confirm your email address to finish setting up your account. The link works for <strong>24 hours</strong>.</p>
  <div class="btn-wrap"><a href="{{ $verifyUrl }}" class="btn">Activate account</a></div>
  <p class="body-text">If you did not create an account, you can ignore this email.</p>
  <p class="note">Button not working? Paste this link into your browser:<br><a href="{{ $verifyUrl }}">{{ $verifyUrl }}</a></p>
</x-email-layout>
