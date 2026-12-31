@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards grid cards-{{ $p['look'] }} per-{{ $p['per'] ?? 'auto' }}">
    @foreach ($p['items'] as $i => $one)
        <div class="card">
            @if ($p['look'] === 'numbered')<span class="mark">{{ sprintf('%02d', $i + 1) }}</span>@elseif ($show($one['mark']))<span class="mark"{{ $at("items.$i.mark") }}>{{ $one['mark'] }}</span>@endif
            <div>
                @if ($show($one['title']))<h3{{ $at("items.$i.title") }}>{{ $one['title'] }}</h3>@endif
                @if (filled($one['image']))<img{{ $picture("items.$i.image") }} src="{{ $one['image'] }}" alt="" loading="lazy">@endif
                @if ($show($one['text']))<p class="lines"{{ $at("items.$i.text") }}>{{ $one['text'] }}</p>@endif
                @if ($editing || (filled($one['button']) && filled($one['url'])))<p class="buttons"><a class="button" @unless ($editing) href="{{ $one['url'] }}" @endunless{{ $at("items.$i.button") }}>{{ $one['button'] }}</a></p>@endif
            </div>
        </div>
    @endforeach
</div>
