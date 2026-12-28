{{-- The wording may include things people typed, so it goes in as plain HTML, never as Markdown. --}}
<x-mail::message>
<h1>{{ str_replace(["\r", "\n"], ' ', $heading) }}</h1>
<p>{!! preg_replace('/\r\n|\r|\n/', '<br>', e($body)) !!}</p>
@if ($url)
<x-mail::button :url="$url">
{{ __('Open') }}
</x-mail::button>
@endif
@if ($stop)
<p><a href="{{ $stop }}">{{ __('Stop these emails') }}</a></p>
@endif
</x-mail::message>
