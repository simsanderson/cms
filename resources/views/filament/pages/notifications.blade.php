<x-filament-panels::page>
    <x-filament::section>
        <p>{{ __('Devices receiving your notifications: :count', ['count' => $this->devices()]) }}</p>
        <p>{{ __('On an iPhone or iPad, install the app first; notifications work from the installed app.') }}</p>
    </x-filament::section>
</x-filament-panels::page>
