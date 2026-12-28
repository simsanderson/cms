<div class="helpline">
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($show($p['text']))<p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p>@endif
    @if ($show($p['phone']))<p class="phone"><a @unless ($editing) href="tel:{{ preg_replace('/[^0-9+]/', '', $p['phone']) }}" @endunless{{ $at('phone') }}>{{ $p['phone'] }}</a></p>@endif
    @if ($editing || $callback || (filled($p['button']) && filled($p['url'])))
        <p class="buttons">
            @if ($editing || (filled($p['button']) && filled($p['url'])))<a class="button" @unless ($editing) href="{{ $p['url'] }}" @endunless{{ $at('button') }}>{{ $p['button'] }}</a>@endif
            @if ($callback)<a class="button outline" @unless ($editing) href="{{ $callback }}" @endunless>{{ __('Ask us to call you') }}</a>@endif
        </p>
    @endif
    @if (! $editing && $p['pin'] === 'yes' && filled($p['phone']))<a class="callbar" href="tel:{{ preg_replace('/[^0-9+]/', '', $p['phone']) }}">{{ __('Call :number', ['number' => $p['phone']]) }}</a>@endif
</div>
