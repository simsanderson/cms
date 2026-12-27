@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<dl class="times">
    @foreach ($p['items'] as $one)
        <div><dt>{{ $one['name'] }}</dt><dd>{{ $one['when'] }}</dd></div>
    @endforeach
</dl>
@if (filled($p['address']))<p class="lines">{{ $p['address'] }}</p>@endif
@if (filled($p['map']))<p><a href="{{ $p['map'] }}" rel="noopener" target="_blank">{{ __('Open the map') }}</a></p>@endif
