<p class="buttons">
    @foreach ($p['items'] as $i => $one)
        @if ($editing || (filled($one['label']) && filled($one['url'])))<a class="button {{ $one['look'] === 'outline' ? 'outline' : '' }}" @unless ($editing) href="{{ $one['url'] }}" @endunless{{ $at("items.$i.label") }}>{{ $one['label'] }}</a>@endif
    @endforeach
</p>
