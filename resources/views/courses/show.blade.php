<x-templated :edit="'/admin/courses/'.$course->id.'/edit'" type="course" :title="$course->shown('title')">
    <div class="lesson">
        @if (! $course->published)<p class="note">{{ __('Draft: only editors can see this page.') }}</p>@endif
        {!! \App\Support\Html::clean($course->shown('body')) !!}
        @include('courses.enroll', ['what' => $course, 'path' => '/courses/'.$course->slug])
        @if ($programs->isNotEmpty())
            <p>{{ __('It is also part of:') }} @foreach ($programs as $program)<a href="{{ url('/programs/'.$program->slug) }}">{{ $program->shown('title') }}</a>@if (! $loop->last), @endif @endforeach</p>
        @endif
        @if ($progress?->started)
            {{-- Said even when the course is shut again, so they know it is still there. --}}
            <p class="sent">{{ $progress->complete ? __('You have completed this course.') : __('You have finished :done of :total lessons.', ['done' => $progress->done, 'total' => $progress->of]) }}@unless ($open) {{ __('Your progress is kept for when you enroll again.') }}@endunless</p>
        @endif
        @if ($lessons->isEmpty())
            <p>{{ __('There are no lessons yet.') }}</p>
        @else
            @if ($open && $next)<p><a href="{{ url('/courses/'.$course->slug.'/'.$next->id) }}">{{ $done->isEmpty() ? __('Start the first lesson') : __('Go on to the next lesson') }}</a></p>@endif
            <h2>{{ __('Lessons') }}</h2>
            <p class="note">{{ trans_choice(':count lesson|:count lessons', $lessons->count()) }}@if ($lessons->sum('minutes')) · {{ \App\Support\Minutes::show((int) $lessons->sum('minutes')) }}@endif</p>
            @if ($course->in_order)<p class="note">{{ __('These lessons are taken in order: each opens when the one before it is finished.') }}</p>@endif
            <ol class="outline">
                @foreach ($lessons as $one)
                    <li>@if ($open && $may->contains($one->id))<a href="{{ url('/courses/'.$course->slug.'/'.$one->id) }}">{{ $one->shown('title') }}</a>@else{{ $one->shown('title') }}@endif @if ($one->minutes)<span class="length">{{ \App\Support\Minutes::show($one->minutes) }}</span>@endif @if ($done->contains($one->id))<span aria-label="{{ __('Finished') }}">✓</span>@endif</li>
                @endforeach
            </ol>
        @endif
        @if ($works->isNotEmpty())
            <h2>{{ __('Assignments and tests') }}</h2>
            <ul>
                @foreach ($works as $one)
                    <li>@if (! $one->lesson_id || $may->contains($one->lesson_id))<a href="{{ url('/courses/'.$course->slug.'/work/'.$one->id) }}">{{ $one->shown('title') }}</a>@else{{ $one->shown('title') }}@endif</li>
                @endforeach
            </ul>
        @endif
        <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
    </div>
</x-templated>
