{{-- Settings sits alone at the foot of the menu; Filament would put an item without a group at the top. --}}
<ul class="fi-sidebar-nav-groups">
    <x-filament-panels::sidebar.item icon="heroicon-o-cog-6-tooth" :url="$url" :active="$active">
        {{ __('Settings') }}
    </x-filament-panels::sidebar.item>
</ul>
