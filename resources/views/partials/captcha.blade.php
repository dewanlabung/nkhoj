@if($captcha = \App\Services\Captcha::config())
<div>
    @if(($captcha['provider'] ?? 'turnstile') === 'recaptcha')
    <div class="g-recaptcha" data-sitekey="{{ $captcha['site_key'] }}"></div>
    <script src="https://www.google.com/recaptcha/api.js" async defer></script>
    @else
    <div class="cf-turnstile" data-sitekey="{{ $captcha['site_key'] }}"></div>
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    @endif
    @error('captcha')<p class="mt-1 text-xs text-red-500">{{ $message }}</p>@enderror
</div>
@endif
