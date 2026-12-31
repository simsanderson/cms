<figure class="audio">
    @if ($show($p['title']) || $show($p['detail']))<figcaption>@if ($show($p['title']))<strong{{ $at('title') }}>{{ $p['title'] }}</strong>@endif @if ($show($p['detail']))<span{{ $at('detail') }}>{{ $p['detail'] }}</span>@endif</figcaption>@endif
    @if (filled($p['url']))<audio controls preload="none" src="{{ $p['url'] }}" data-player></audio>@include('partials.player')@endif
</figure>
