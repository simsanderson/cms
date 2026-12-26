{{-- Whether this device gets notifications is something only the browser knows, so it is asked here. --}}
<div
    x-data="{ state: null, async refresh() { this.state = await window.cmsPush.state() } }"
    x-init="refresh()"
    x-on:cms-push-changed.window="refresh(); $wire.$refresh()"
    style="display: grid; gap: .75rem; justify-items: start"
>
    <p x-show="state === 'on'" x-cloak><strong>{{ __('Notifications are on for this device.') }}</strong></p>
    <p x-show="state === 'off'" x-cloak>{{ __('Notifications are off for this device.') }}</p>
    <p x-show="state === 'blocked'" x-cloak>{{ __('Notifications are blocked for this site. Allow them in your browser settings for this site.') }}</p>
    <p x-show="state === 'unsupported'" x-cloak>{{ __('This browser cannot receive notifications.') }}</p>

    <x-filament::button x-show="state === 'off'" x-cloak x-on:click="window.cmsPush.turnOn()">{{ __('Turn on for this device') }}</x-filament::button>
    <x-filament::button x-show="state === 'on'" x-cloak color="gray" x-on:click="window.cmsPush.turnOff()">{{ __('Turn off for this device') }}</x-filament::button>
</div>
