@if ($editing || $courses->isNotEmpty())
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($courses->isNotEmpty())
        <ul class="shop">
            @foreach ($courses as $course)
                @include('courses.card')
            @endforeach
        </ul>
        <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
    @else
        <p>{{ __('Nothing to show here yet.') }}</p>
    @endif
@endif
