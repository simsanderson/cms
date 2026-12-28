<p class="copyright">&copy; {{ now()->year }} <span{{ $at('text') }}>{{ filled($p['text']) ? $p['text'] : config('app.name') }}</span></p>
