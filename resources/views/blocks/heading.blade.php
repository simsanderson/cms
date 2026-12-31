@if ($show($p['eyebrow']))<p class="eyebrow"{{ $at('eyebrow') }}>{{ $p['eyebrow'] }}</p>@endif
{{-- Words between *stars* are picked out; the builder shows the stars so they can be edited. --}}
@php($words = $editing ? e($p['text']) : preg_replace('/\*([^*]+)\*/', '<em class="mark">$1</em>', e($p['text'])))
@if ($p['level'] === '1')<h1{{ $at('text') }}>{!! $words !!}</h1>@elseif ($p['level'] === '3')<h3{{ $at('text') }}>{!! $words !!}</h3>@else<h2{{ $at('text') }}>{!! $words !!}</h2>@endif
@if ($show($p['intro']))<p class="intro lines"{{ $at('intro') }}>{{ $p['intro'] }}</p>@endif
