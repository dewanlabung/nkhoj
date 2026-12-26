<x-email-layout>
  <h1 class="title">{{ $title }}</h1>
  @if(!empty($name))<p class="body-text">{{ $greeting ?? 'Hi' }} {{ $name }},</p>@endif
  <p class="body-text">{{ $intro }}</p>
  <div class="code">{{ $code }}</div>
  <p class="body-text">{{ $expires }}</p>
  <p class="note">{{ $warning ?? 'If you did not ask for this code, ignore this email. Never share the code with anyone.' }}</p>
</x-email-layout>
