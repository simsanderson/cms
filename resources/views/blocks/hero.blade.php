<div class="hero {{ filled($p['image']) ? 'pictured' : '' }}">
    @if (filled($p['image']))<img src="{{ $p['image'] }}" alt=""{{ $picture('image') }}>@endif
    <div>
        @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
        @if ($show($p['text']))<p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p>@endif
        @if ($editing || (filled($p['button']) && filled($p['url'])))<p class="buttons"><a class="button" @unless ($editing) href="{{ $p['url'] }}" @endunless{{ $at('button') }}>{{ $p['button'] }}</a></p>@endif
    </div>
</div>
