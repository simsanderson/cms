{{-- Asked once. Until they agree, nothing that counts or advertises is loaded. --}}
@php($notice = \App\Support\Consent::notice())
@if ($notice && ! request()->cookie('consent') && ! $draft)
    <div class="cookie-notice" role="region" aria-label="{{ __('Cookies') }}">
        <p>{{ $notice['text'] }}@if ($notice['link']) <a href="{{ $notice['link'] }}">{{ __('Read more') }}</a>@endif</p>
        <div>
            <button type="button" data-consent="all">{{ __('Accept') }}</button>
            <button type="button" class="quiet" data-consent="needed">{{ __('Only what is needed') }}</button>
        </div>
    </div>
    <style>
        .cookie-notice { position: fixed; inset-inline: var(--space-3); bottom: var(--space-3); z-index: 80; max-width: 40rem; margin-inline: auto; padding: var(--space-4); background: var(--color-surface); color: var(--color-text); border: 1px solid var(--color-line); border-radius: var(--corner-small); box-shadow: var(--shadow-raised); }
        .cookie-notice p { margin: 0 0 var(--space-3); }
        .cookie-notice div { display: flex; flex-wrap: wrap; gap: var(--space-2); }
        .cookie-notice button { padding: .5rem var(--space-4); font: inherit; cursor: pointer; border-radius: var(--corner-small); border: 1px solid var(--color-accent); background: var(--color-accent); color: var(--color-on-accent, #fff); }
        .cookie-notice button.quiet { background: transparent; color: inherit; border-color: var(--color-line); }
    </style>
    <script>
        document.querySelectorAll('[data-consent]').forEach((button) => button.addEventListener('click', () => {
            document.cookie = 'consent=' + button.dataset.consent + '; path=/; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
            if (button.dataset.consent === 'all') location.reload();
            else button.closest('.cookie-notice').remove();
        }));
    </script>
@endif
