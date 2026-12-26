<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
{{--
    No dark colours of our own, on purpose (owner's phone, 2026-12-26): Outlook applies them and then
    flips them again, which comes out grey. Given only a light design, mail apps darken it cleanly.
--}}
{!! $head ?? '' !!}
</head>
<body>
<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="card" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell">
{!! $header ?? '' !!}
{!! Illuminate\Mail\Markdown::parse($slot) !!}
{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
<table class="footer" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>
