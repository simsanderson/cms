<x-filament::dropdown placement="bottom-end">
    <x-slot name="trigger">
        <x-filament::button color="gray" icon="heroicon-o-language" size="sm">{{ $languages[app()->getLocale()] ?? 'English' }}</x-filament::button>
    </x-slot>

    <x-filament::dropdown.list>
        @foreach ($languages as $code => $name)
            <x-filament::dropdown.list.item tag="a" :href="url('/language/' . $code)">{{ $name }}</x-filament::dropdown.list.item>
        @endforeach
    </x-filament::dropdown.list>
</x-filament::dropdown>
