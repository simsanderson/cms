<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $page->is_home ? config('app.name') : $page->title . ' - ' . config('app.name') }}</title>
    @unless ($page->published)<meta name="robots" content="noindex">@endunless
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; font: 1.0625rem/1.65 system-ui, sans-serif; }
        header, main { max-width: 44rem; margin: 0 auto; padding: 1rem 1.25rem; }
        header a { color: inherit; font-weight: 700; text-decoration: none; }
        h1, h2, h3 { line-height: 1.25; }
        img, video, iframe { max-width: 100%; height: auto; }
        table { display: block; overflow-x: auto; }
        .draft { background: #fde68a; color: #111; text-align: center; padding: .4rem; }
    </style>
</head>
<body>
    @unless ($page->published)<div class="draft">Draft: only editors can see this page.</div>@endunless
    <header><a href="{{ url('/') }}">{{ config('app.name') }}</a></header>
    <main>
        <h1>{{ $page->title }}</h1>
        {!! str($page->body ?? '')->sanitizeHtml() !!}
    </main>
</body>
</html>
