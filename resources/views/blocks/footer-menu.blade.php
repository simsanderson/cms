@php($footer = \App\Models\MenuItem::tree('footer'))
@if ($footer->isNotEmpty())
    <nav aria-label="{{ __('Footer') }}">
        <ul>
            @foreach ($footer as $entry)
                <li>
                    <x-menu-link :item="$entry['item']" />
                    @if ($entry['children']->isNotEmpty())
                        <ul>
                            @foreach ($entry['children'] as $child)
                                <li><x-menu-link :item="$child" /></li>
                            @endforeach
                        </ul>
                    @endif
                </li>
            @endforeach
        </ul>
    </nav>
@endif
