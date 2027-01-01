@props(string $title = '', string $lang = 'en', ?Html $footer = null)
<!doctype html>
<html lang="{{ $lang }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<title>{{ $title }}</title>
</head>
<body style="margin: 0; padding: 0; background: #f4f3ee;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background: #f4f3ee;">
<tr><td align="center" style="padding: 32px 16px;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width: 560px; background: #ffffff; border-radius: 12px;">
<tr><td style="padding: 32px; color: #2b3640; font: 16px/1.6 system-ui, -apple-system, 'Segoe UI', sans-serif;">
{{ $slot }}
</td></tr>
</table>
@isset($footer)
<p style="max-width: 560px; margin: 20px auto 0; color: #55636f; font: 14px/1.5 system-ui, -apple-system, 'Segoe UI', sans-serif;">{{ $footer }}</p>
@endisset
</td></tr>
</table>
</body>
</html>
