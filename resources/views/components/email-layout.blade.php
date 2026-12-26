{{-- Shared frame for every account and notification email. Colour and logo follow the site's settings. --}}
@php
    $site = app(\App\Services\SiteSettingsService::class)->get();
    $brand = $site['appearance']['brand_color'] ?? '#6366f1';
    $brand = preg_match('/^#[0-9a-fA-F]{6}$/', $brand) ? $brand : '#6366f1';
    $name = $site['site_name'] ?? config('app.name');
    $logo = $site['logo_light_url'] ?? null;
    // Mail apps need a full address, and none of them show SVG.
    $logo = $logo && !str_ends_with(strtolower($logo), '.svg') ? url($logo) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <title>{{ $name }}</title>
  <style>
    body{margin:0;padding:0;background:#f3f4f6;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Arial,'Noto Sans Devanagari',sans-serif}
    .card{width:100%;max-width:520px;background:#ffffff;border:1px solid #e5e7eb;border-radius:12px;border-top:4px solid {{ $brand }};text-align:left}
    .brand{padding:24px 32px 0}
    .brand a{font-size:20px;font-weight:800;color:{{ $brand }};text-decoration:none}
    .brand img{max-height:36px;max-width:200px;border:0}
    .content{padding:20px 32px 28px}
    .title{font-size:21px;font-weight:700;color:#111827;margin:0 0 14px;line-height:1.35}
    .body-text{font-size:15px;color:#374151;line-height:1.7;margin:0 0 14px}
    .btn{display:inline-block;padding:13px 28px;background:{{ $brand }};color:#ffffff !important;text-decoration:none;font-size:15px;font-weight:600;border-radius:8px}
    .btn-wrap{margin:22px 0}
    .code{display:block;text-align:center;font-family:'SFMono-Regular',Consolas,monospace;font-size:32px;font-weight:700;letter-spacing:8px;color:#111827;background:#f9fafb;border:1px dashed {{ $brand }};border-radius:10px;padding:18px 8px;margin:20px 0}
    .facts{width:100%;border-collapse:collapse;margin:8px 0 18px;font-size:14px}
    .facts td{padding:9px 0;border-bottom:1px solid #f3f4f6;color:#111827;vertical-align:top}
    .facts td:first-child{color:#6b7280;width:110px}
    .note{font-size:12px;color:#6b7280;line-height:1.6;margin:18px 0 0;padding-top:14px;border-top:1px solid #f3f4f6}
    .note a{color:{{ $brand }};word-break:break-all}
    .footer{padding:18px 32px 26px;font-size:12px;color:#9ca3af;line-height:1.7;text-align:center}
    .footer a{color:#6b7280}
    @media(max-width:560px){.brand,.content,.footer{padding-left:20px !important;padding-right:20px !important}}
  </style>
</head>
<body>
  <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f4f6">
    <tr>
      <td align="center" style="padding:28px 12px">
        <table role="presentation" class="card" cellpadding="0" cellspacing="0">
          <tr><td class="brand"><a href="{{ url('/') }}">@if($logo)<img src="{{ $logo }}" alt="{{ $name }}">@else{{ $name }}@endif</a></td></tr>
          <tr><td class="content">{{ $slot }}</td></tr>
        </table>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:520px">
          <tr>
            <td class="footer">
              {{ $footer ?? 'This is an automatic message about your account. Please do not reply to it.' }}<br>
              <a href="{{ url('/') }}">{{ $name }}</a> &nbsp;·&nbsp; <a href="{{ url('/account/notifications') }}">Email preferences</a>
            </td>
          </tr>
        </table>
      </td>
    </tr>
  </table>
</body>
</html>
