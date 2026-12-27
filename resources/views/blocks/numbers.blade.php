@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<dl class="numbers">
    @foreach ($p['items'] as $i => $one)
        <div><dt{{ $at("items.$i.number") }}>{{ $one['number'] }}</dt><dd{{ $at("items.$i.label") }}>{{ $one['label'] }}</dd></div>
    @endforeach
</dl>
