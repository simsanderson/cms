<x-filament::dropdown placement="bottom-end">
    <x-slot name="trigger">
        <x-filament::button color="gray" icon="heroicon-o-arrows-right-left" size="sm">{{ __('Sites') }}</x-filament::button>
    </x-slot>

    <x-filament::dropdown.list>
        @foreach ($sites as $site)
            <x-filament::dropdown.list.item tag="a" :href="$site->url . '/admin'" icon="heroicon-o-globe-alt">
                {{ $site->name }}
            </x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
