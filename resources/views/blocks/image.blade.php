@if (filled($p['src']))
    <figure>
        @if (filled($p['url']))<a href="{{ $p['url'] }}">@endif
        <img{{ $picture('src') }} src="{{ $p['src'] }}" alt="{{ $p['alt'] }}" loading="lazy"@if (($p['size'] ?? '') === 'small') class="small"@endif>
        @if (filled($p['url']))</a>@endif
        @if ($show($p['caption']))<figcaption{{ $at('caption') }}>{{ $p['caption'] }}</figcaption>@endif
    </figure>
@endif
