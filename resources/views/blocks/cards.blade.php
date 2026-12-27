@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $i => $one)
        <div class="card">
            @if (filled($one['image']))<img src="{{ $one['image'] }}" alt="" loading="lazy">@endif
            <h3{{ $at("items.$i.title") }}>{{ $one['title'] }}</h3>
            @if ($show($one['text']))<p class="lines"{{ $at("items.$i.text") }}>{{ $one['text'] }}</p>@endif
            @if ($editing || (filled($one['button']) && filled($one['url'])))<p class="buttons"><a class="button" @unless ($editing) href="{{ $one['url'] }}" @endunless{{ $at("items.$i.button") }}>{{ $one['button'] }}</a></p>@endif
        </div>
    @endforeach
</div>
