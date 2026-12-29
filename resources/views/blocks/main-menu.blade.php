@php($menu = \App\Models\MenuItem::tree('header'))
@if ($menu->isNotEmpty())
    <nav @class(['menu', 'panel' => $p['submenus'] === 'panel', 'capitals' => $p['letters'] === 'capitals']) id="site-menu" aria-label="{{ __('Menu') }}">
        <button type="button" class="drawer-close" aria-label="{{ __('Close menu') }}" title="{{ __('Close menu') }}">&times;</button>
        <ul>
            @foreach ($menu as $entry)
                <li>
                    <x-menu-link :item="$entry['item']" />
                    @if ($entry['children']->isNotEmpty())
                        <details>
                            <summary aria-label="{{ __('More under :name', ['name' => $entry['item']->text()]) }}">&#9662;</summary>
                            <ul>
                                @foreach ($entry['children'] as $child)
                                    <li><x-menu-link :item="$child" /></li>
                                @endforeach
                            </ul>
                        </details>
                    @endif
                </li>
            @endforeach
            {{-- Links with no room on a wide screen are moved in here by the script below. --}}
            <li class="more" hidden>
                <details>
                    <summary>{{ __('More') }} &#9662;</summary>
                    <ul></ul>
                </details>
            </li>
        </ul>
    </nav>
    <button type="button" class="burger" aria-controls="site-menu" aria-expanded="false" aria-label="{{ __('Menu') }}" title="{{ __('Menu') }}">&#9776;</button>
@endif
