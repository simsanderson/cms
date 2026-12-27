@if (filled($p['src']))
    <figure>
        @if (filled($p['url']))<a href="{{ $p['url'] }}">@endif
        <img src="{{ $p['src'] }}" alt="{{ $p['alt'] }}" loading="lazy">
        @if (filled($p['url']))</a>@endif
        @if (filled($p['caption']))<figcaption>{{ $p['caption'] }}</figcaption>@endif
    </figure>
@endif
