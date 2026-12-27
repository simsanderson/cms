@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $i => $one)
        <blockquote class="card"><p class="lines"{{ $at("items.$i.quote") }}>{{ $one['quote'] }}</p>@if ($show($one['name']))<footer{{ $at("items.$i.name") }}>{{ $one['name'] }}</footer>@endif</blockquote>
    @endforeach
</div>
