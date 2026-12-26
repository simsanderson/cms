<x-filament-panels::page>
    <x-filament::section>
        @php($installed = \App\Services\SelfUpdate::installed())

        <p>{{ __('Installed:') }} {{ $installed ? substr($installed, 0, 7) : __('unknown (not installed from a download)') }}</p>

        @if ($problem)
            <p>{{ $problem }}</p>
        @else
            <p>{{ __('Latest:') }} {{ substr($latest, 0, 7) }}</p>
            <p><strong>{{ $latest === $installed ? __('This site is up to date.') : __('An update is available.') }}</strong></p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
