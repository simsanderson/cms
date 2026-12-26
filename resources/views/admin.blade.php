<!doctype html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" dir="{{ \App\Services\Languages::direction() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ config('app.name') }}</title>
    {{-- Light or dark before anything is drawn. The same choice as the public site. --}}
    <script>
        (() => {
            const chosen = localStorage.getItem('theme');
            if (chosen === 'dark' || ((! chosen || chosen === 'system') && matchMedia('(prefers-color-scheme: dark)').matches)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    @include('pwa', ['manifest' => 'admin-manifest'])
    @viteReactRefresh
    @vite(['resources/css/app.css', 'resources/js/app.tsx'])
    <x-inertia::head />
</head>
<body class="min-h-screen antialiased">
    <x-inertia::app />
</body>
</html>
