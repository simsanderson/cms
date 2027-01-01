@if ($editing || $url)
<div class="give">
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($show($p['text']))<p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p>@endif
    @if ($url)
        <p class="buttons">
            @foreach ($amounts as $amount)
                <a class="button outline" @unless ($editing) href="{{ $url.'?amount='.$amount }}" @endunless>{{ $amount }} {{ $currency }}</a>
            @endforeach
            <a class="button" @unless ($editing) href="{{ $url }}" @endunless{{ $at('button') }}>{{ filled($p['button']) ? $p['button'] : __('Donate') }}</a>
        </p>
    @elseif ($editing)
        <p>{{ __('Choose a form that takes a payment.') }}</p>
    @endif
</div>
@endif
