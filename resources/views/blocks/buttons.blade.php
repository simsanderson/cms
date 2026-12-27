<p class="buttons">
    @foreach ($p['items'] as $one)
        @if (filled($one['label']) && filled($one['url']))<a class="button {{ $one['look'] === 'outline' ? 'outline' : '' }}" href="{{ $one['url'] }}">{{ $one['label'] }}</a>@endif
    @endforeach
</p>
