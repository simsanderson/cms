<div class="helpline">
    @if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
    @if (filled($p['text']))<p class="lines">{{ $p['text'] }}</p>@endif
    @if (filled($p['phone']))<p class="phone"><a href="tel:{{ preg_replace('/[^0-9+]/', '', $p['phone']) }}">{{ $p['phone'] }}</a></p>@endif
    @if (filled($p['button']) && filled($p['url']))<p class="buttons"><a class="button" href="{{ $p['url'] }}">{{ $p['button'] }}</a></p>@endif
</div>
