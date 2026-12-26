<x-filament-panels::page>
    <x-filament::section>
        @php($installed = \App\Services\SelfUpdate::installed())

        <p>Installed: {{ $installed ? substr($installed, 0, 7) : 'unknown (not installed from a download)' }}</p>

        @if ($problem)
            <p>{{ $problem }}</p>
        @else
            <p>Latest: {{ substr($latest, 0, 7) }}</p>
            <p><strong>{{ $latest === $installed ? 'This site is up to date.' : 'An update is available.' }}</strong></p>
        @endif
    </x-filament::section>
</x-filament-panels::page>
