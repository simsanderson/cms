@php($languages = \App\Services\Languages::all())
@if (count($languages) > 1)
    <nav aria-label="{{ __('Language') }}">
        @foreach ($languages as $code => $name)
            <a href="{{ url('/language/' . $code) }}" @if ($code === app()->getLocale()) aria-current="true" @endif>{{ $name }}</a>
        @endforeach
    </nav>
@endif
