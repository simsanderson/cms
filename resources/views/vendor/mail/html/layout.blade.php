<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>{{ config('app.name') }}</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
{{--
    Mail apps repaint dark colours of their own accord, turning them muddy grey. A colour drawn as a
    one-colour gradient is left alone, so every dark surface has both. [data-ogsc] is Outlook's mark.
--}}
<style>
@media (prefers-color-scheme: dark) {
body, .wrapper { background-color: #09090b !important; background-image: linear-gradient(#09090b, #09090b) !important; }
.card { background-color: #18181b !important; background-image: linear-gradient(#18181b, #18181b) !important; border-color: #27272a !important; border-top-color: #b45309 !important; }
.content-cell h1, .content-cell p, .content-cell li, .content-cell td, .content-cell strong { color: #f4f4f5 !important; }
.content-cell .brand, .subcopy a { color: #f59e0b !important; }
.subcopy { border-color: #27272a !important; }
.content-cell .subcopy p, .footer p, .footer a { color: #a1a1aa !important; }
}
[data-ogsc] .content-cell h1, [data-ogsc] .content-cell p { color: #f4f4f5 !important; }
[data-ogsc] .content-cell .brand { color: #f59e0b !important; }
</style>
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
