<x-templated type="course" :title="$course->shown('title')">
    <div class="lesson">
        @if (! $course->published)<p class="note">{{ __('Draft: only editors can see this page.') }}</p>@endif
        {!! \App\Support\Html::clean($course->shown('body')) !!}
        @if ($lessons->isEmpty())
            <p>{{ __('There are no lessons yet.') }}</p>
        @else
            <p><a href="{{ url('/courses/'.$course->slug.'/'.$lessons->first()->id) }}">{{ __('Start the first lesson') }}</a></p>
            <h2>{{ __('Lessons') }}</h2>
            <ol>
                @foreach ($lessons as $one)
                    <li><a href="{{ url('/courses/'.$course->slug.'/'.$one->id) }}">{{ $one->shown('title') }}</a></li>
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
