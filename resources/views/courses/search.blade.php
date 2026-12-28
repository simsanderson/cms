<form class="search" role="search" action="{{ url('/courses') }}">
    <input type="search" name="q" value="{{ $words }}" maxlength="100" aria-label="{{ __('Search courses') }}" placeholder="{{ __('Search courses') }}">
    <button>{{ __('Search') }}</button>
</form>
@if ($categories)
    <nav class="chips" aria-label="{{ __('Category') }}">
        @foreach ($categories as $one => $count)
            <a href="{{ url('/courses').'?category='.urlencode($one) }}" @if ($category === $one) aria-current="page" @endif>{{ \App\Support\Own::t($one) }} <span>{{ $count }}</span></a>
        @endforeach
    </nav>
@endif
