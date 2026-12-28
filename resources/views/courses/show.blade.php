<x-templated type="course" :title="$course->shown('title')">
    <div class="lesson">
        @if (! $course->published)<p class="note">{{ __('Draft: only editors can see this page.') }}</p>@endif
        {!! \App\Support\Html::clean($course->shown('body')) !!}
        @include('courses.enroll', ['what' => $course, 'path' => '/courses/'.$course->slug])
        @if ($programs->isNotEmpty())
            <p>{{ __('It is also part of:') }} @foreach ($programs as $program)<a href="{{ url('/programs/'.$program->slug) }}">{{ $program->shown('title') }}</a>@if (! $loop->last), @endif @endforeach</p>
        @endif
        @if ($lessons->isEmpty())
            <p>{{ __('There are no lessons yet.') }}</p>
        @else
            @if ($open)<p><a href="{{ url('/courses/'.$course->slug.'/'.$lessons->first()->id) }}">{{ __('Start the first lesson') }}</a></p>@endif
            <h2>{{ __('Lessons') }}</h2>
            <ol>
                @foreach ($lessons as $one)
                    <li>@if ($open)<a href="{{ url('/courses/'.$course->slug.'/'.$one->id) }}">{{ $one->shown('title') }}</a>@else{{ $one->shown('title') }}@endif</li>
                @endforeach
            </ol>
        @endif
        @if ($works->isNotEmpty())
            <h2>{{ __('Assignments and tests') }}</h2>
            <ul>
                @foreach ($works as $one)
                    <li><a href="{{ url('/courses/'.$course->slug.'/work/'.$one->id) }}">{{ $one->shown('title') }}</a></li>
                @endforeach
            </ul>
        @endif
        <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
    </div>
</x-templated>
