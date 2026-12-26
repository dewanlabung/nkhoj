<x-email-layout>
  <h1 class="title">Your email settings work</h1>
  <p class="body-text">This is a test from {{ config('app.name') }}. If you can read it, outgoing mail is set up correctly.</p>
  <p class="body-text">Sent {{ now()->format('j M Y, g:i a') }}.</p>
</x-email-layout>
