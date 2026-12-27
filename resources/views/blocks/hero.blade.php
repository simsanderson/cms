<div class="hero {{ filled($p['image']) ? 'pictured' : '' }}">
    @if (filled($p['image']))<img src="{{ $p['image'] }}" alt="">@endif
    <div>
        @if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
        @if (filled($p['text']))<p class="lines">{{ $p['text'] }}</p>@endif
        @if (filled($p['button']) && filled($p['url']))<p class="buttons"><a class="button" href="{{ $p['url'] }}">{{ $p['button'] }}</a></p>@endif
    </div>
</div>
