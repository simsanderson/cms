@php($languages = \App\Services\Languages::all())
@if (count($languages) > 1)
    <details class="language-menu">
        <summary aria-label="{{ __('Language') }}: {{ $languages[app()->getLocale()] ?? '' }}">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c3 3.2 3 14.8 0 18M12 3c-3 3.2-3 14.8 0 18"/></svg>
            <span class="full">{{ $languages[app()->getLocale()] ?? '' }}</span><span class="short" aria-hidden="true">{{ strtoupper(app()->getLocale()) }}</span>
        </summary>
        <ul>
            @foreach ($languages as $code => $name)
                <li><a href="{{ url('/language/' . $code) }}" lang="{{ $code }}" @if ($code === app()->getLocale()) aria-current="true" @endif>{{ $name }}</a></li>
            @endforeach
        </ul>
    </details>
    @once
    <script>
    // Closed by a press elsewhere or Escape, as the other header menus are.
    ['click', 'keydown'].forEach((type) => document.addEventListener(type, (event) => {
        if (type === 'keydown' && event.key !== 'Escape') return;
        document.querySelectorAll('.language-menu[open]').forEach((menu) => { if (type === 'keydown' || !menu.contains(event.target)) menu.open = false; });
    }));
    </script>
    @endonce
@endif
