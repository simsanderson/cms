<figure class="quote">
    <blockquote><p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p></blockquote>
    @if ($show($p['name']) || $show($p['detail']))<figcaption>@if ($show($p['name']))<strong{{ $at('name') }}>{{ $p['name'] }}</strong>@endif @if ($show($p['detail']))<span{{ $at('detail') }}>{{ $p['detail'] }}</span>@endif</figcaption>@endif
</figure>
