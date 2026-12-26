<!DOCTYPE html>
<html>
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"></head>
<body style="margin:0;padding:24px 12px;background:#f5f6f8;font-family:Arial,Helvetica,sans-serif;color:#1f2937;line-height:1.6">
    <div style="max-width:600px;margin:0 auto;background:#ffffff;border-radius:12px;padding:28px 24px">
        {{-- Written by an administrator in the editor. --}}
        {!! $body !!}
    </div>
    <p style="max-width:600px;margin:16px auto 0;text-align:center;font-size:12px;color:#8b919c">
        {{ $site }}
        @if($unsubscribe)<br>You get this because you are on our mailing list. <a href="{{ $unsubscribe }}" style="color:#8b919c">Unsubscribe</a>@endif
    </p>
</body>
</html>
