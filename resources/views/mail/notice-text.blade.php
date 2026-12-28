{!! $heading !!}

{!! $body !!}
@if ($url)

{!! $url !!}
@endif
@if ($stop)

{!! __('Stop these emails') !!}: {!! $stop !!}
@endif

{!! config('app.name') !!}
