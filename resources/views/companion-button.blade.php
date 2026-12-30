{{-- The companion on the public pages, for the owner alone. --}}
@if (auth()->user()?->can('owner') && ! \App\Services\Design::previewing())
    <button type="button" id="companion-open" aria-label="{{ __('Companion') }}" aria-expanded="false">&#10022;</button>
    <iframe id="companion-window" title="{{ __('Companion') }}" data-src="{{ url('/admin/companion') }}?panel=1&amp;on={{ urlencode('/'.ltrim(request()->path(), '/')) }}" hidden></iframe>
    <style>
        #companion-open { position: fixed; inset-inline-end: 1rem; bottom: 1rem; z-index: 90; width: 3rem; height: 3rem; border: 0; border-radius: 50%; background: var(--color-accent); color: var(--color-on-accent); font-size: 1.4rem; cursor: pointer; box-shadow: var(--shadow-raised); }
        #companion-window { position: fixed; inset-inline-end: 1rem; bottom: 4.75rem; z-index: 90; width: min(26rem, calc(100vw - 2rem)); height: min(36rem, calc(100vh - 7rem)); border: 1px solid var(--color-line); border-radius: .5rem; background: var(--color-surface); box-shadow: var(--shadow-raised); }
        @media print { #companion-open, #companion-window { display: none; } }
    </style>
    <script>
    document.getElementById('companion-open').addEventListener('click', (event) => {
        const frame = document.getElementById('companion-window');
        if (!frame.src) frame.src = frame.dataset.src;
        frame.hidden = !frame.hidden;
        event.currentTarget.setAttribute('aria-expanded', String(!frame.hidden));
    });
    </script>
@endif
