@if ($show($p['eyebrow']))<p class="eyebrow"{{ $at('eyebrow') }}>{{ $p['eyebrow'] }}</p>@endif
@if ($p['level'] === '3')<h3{{ $at('text') }}>{{ $p['text'] }}</h3>@else<h2{{ $at('text') }}>{{ $p['text'] }}</h2>@endif
@if ($show($p['intro']))<p class="intro lines"{{ $at('intro') }}>{{ $p['intro'] }}</p>@endif
