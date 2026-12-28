<x-site :title="__('My account')">
    <h1>{{ __('My account') }}</h1>
    <div class="form">
        <p>{{ $user->name }} · {{ $user->email }}</p>
        @if ($user->number)
            <p>{{ __('Your member number') }}: <strong>{{ $user->number }}</strong></p>
        @endif
        <h2>{{ __('Notifications') }}</h2>
        {{-- Whether this device gets them is something only the browser knows, so the script says which line to show. --}}
        <p data-push="on" hidden>{{ __('Notifications are on for this device.') }}</p>
        <p data-push="off" hidden>{{ __('Notifications are off for this device.') }}</p>
        <p data-push="blocked" hidden>{{ __('Notifications are blocked for this site. Allow them in your browser settings for this site.') }}</p>
        <p data-push="unsupported" hidden>{{ __('This browser cannot receive notifications.') }}</p>
        <button type="button" data-push="off" data-turn="turnOn" hidden>{{ __('Turn on for this device') }}</button>
        <button type="button" data-push="on" data-turn="turnOff" hidden>{{ __('Turn off for this device') }}</button>
    </div>
    <script>
        (() => {
            const show = () => window.cmsPush?.state().then((state) => document.querySelectorAll('[data-push]').forEach((el) => { el.hidden = el.dataset.push !== state; }));
            document.querySelectorAll('[data-turn]').forEach((button) => button.addEventListener('click', () => window.cmsPush[button.dataset.turn]()));
            window.addEventListener('cms-push-changed', show);
            show();
        })();
    </script>
</x-site>
