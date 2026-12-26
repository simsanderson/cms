{{-- What a browser needs to offer "Install app". $manifest names which of the two apps this page belongs to. --}}
<link rel="manifest" href="{{ url($manifest) }}">
<link rel="apple-touch-icon" href="{{ asset('app-icons/apple-touch-icon.png') }}">
<meta name="theme-color" content="#b45309">
<meta name="apple-mobile-web-app-title" content="{{ config('app.name') }}">
<script>
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register(@js(asset('sw.js')));
    }
</script>
