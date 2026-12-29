@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<ol class="steps steps-{{ $p['look'] }}">
    @foreach ($p['items'] as $i => $one)
        <li><strong class="lines"{{ $at("items.$i.title") }}>{{ $one['title'] }}</strong>@if ($show($one['text']))<p class="lines"{{ $at("items.$i.text") }}>{{ $one['text'] }}</p>@endif</li>
    @endforeach
</ol>
