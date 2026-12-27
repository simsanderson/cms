<div class="helpline">
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($show($p['text']))<p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p>@endif
    @if ($show($p['phone']))<p class="phone"><a @unless ($editing) href="tel:{{ preg_replace('/[^0-9+]/', '', $p['phone']) }}" @endunless{{ $at('phone') }}>{{ $p['phone'] }}</a></p>@endif
    @if ($editing || (filled($p['button']) && filled($p['url'])))<p class="buttons"><a class="button" @unless ($editing) href="{{ $p['url'] }}" @endunless{{ $at('button') }}>{{ $p['button'] }}</a></p>@endif
</div>
