@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<dl class="times">
    @foreach ($p['items'] as $i => $one)
        <div><dt{{ $at("items.$i.name") }}>{{ $one['name'] }}</dt><dd{{ $at("items.$i.when") }}>{{ $one['when'] }}</dd></div>
    @endforeach
</dl>
@if ($show($p['address']))<p class="lines"{{ $at('address') }}>{{ $p['address'] }}</p>@endif
@if (filled($p['map']))<p><a href="{{ $p['map'] }}" rel="noopener" target="_blank">{{ __('Open the map') }}</a></p>@endif
