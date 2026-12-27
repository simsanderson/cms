@php($buttons = \App\Models\MenuItem::tree('buttons'))
@if ($buttons->isNotEmpty())
    <div class="cta">
        @foreach ($buttons as $entry)
            @php($hex = \App\Support\Colors::hex($entry['item']->color))
            <x-menu-link :item="$entry['item']" class="btn" :look="$entry['item']->style === 'outline' ? 'border-color:' . $hex : 'border-color:' . $hex . ';background:' . $hex . ';color:#fff'" />
        @endforeach
    </div>
@endif
