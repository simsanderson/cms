<x-templated :edit="'/admin/courses/'.$course->id.'/edit'" type="course" :title="$course->shown('title')">
    @include('courses.styles')
    @php($o = \App\Support\Outline::for($course, auth()->user()))
    <div class="course-page">
        @if (! $course->published)<p class="note">{{ __('Draft: only editors can see this page.') }}</p>@endif
        @if ($progress?->complete)
            <section class="congratulations card-box">
                @include('courses.icon', ['is' => 'award'])
                <h2>{{ __('Well done!') }}</h2>
                <p>{{ __('You have completed this course.') }}</p>
                @if ($o->certificate)<p><a class="big-button" href="{{ $o->certificate->url() }}">{{ __('See your certificate') }}</a></p>@endif
            </section>
        @endif
        <div class="course-head">
            <div class="stage lesson">
                {!! \App\Support\Html::clean($course->shown('body')) !!}
                @if ($lessons->isEmpty())<p>{{ __('There are no lessons yet.') }}</p>@endif
                @if ($o->lessons->isNotEmpty() || $o->works->isNotEmpty())
                    <h2>{{ __('Course contents') }}</h2>
                    @if ($opensOn)<p class="sent">{{ __('The lessons open on :date.', ['date' => $opensOn->translatedFormat('j F Y')]) }}</p>@endif
                    @if ($course->in_order)<p class="note">{{ __('These lessons are taken in order: each opens when the one before it is finished.') }}</p>@endif
                    <div class="card-box">@include('courses.curriculum')</div>
                @endif
                <p><a href="{{ url('/courses') }}">{{ __('All courses') }}</a></p>
                @if ($open)@include('courses.questions', ['lesson' => null])@endif
            </div>
            <aside class="course-card card-box">
                @if ($course->image)<img src="{{ $course->image->url }}" alt="">@endif
                @if ($progress?->started)
                    @include('courses.bar', ['progress' => $progress])
                    @unless ($progress->complete)<p class="sent">{{ __('You have finished :done of :total lessons.', ['done' => $progress->done, 'total' => $progress->of]) }}@unless ($open) {{ __('Your progress is kept for when you enroll again.') }}@endunless</p>@endunless
                @endif
                @if ($open && $next)
                    <a class="big-button" href="{{ url('/courses/'.$course->slug.'/'.$next->id) }}">{{ $done->isEmpty() ? __('Start the first lesson') : __('Go on to the next lesson') }}</a>
                @elseif ($open && $lessons->isNotEmpty() && ! $opensOn)
                    <a class="big-button" href="{{ url('/courses/'.$course->slug.'/'.$lessons->first()->id) }}">{{ __('Look through the lessons again') }}</a>
                @endif
                @include('courses.enroll', ['what' => $course, 'path' => '/courses/'.$course->slug])
                <ul class="facts">
                    <li>@include('courses.icon', ['is' => 'video']){{ trans_choice(':count lesson|:count lessons', $lessons->count()) }}@if ($lessons->sum('minutes')) · {{ \App\Support\Minutes::show((int) $lessons->sum('minutes')) }}@endif</li>
                    @if ($works->isNotEmpty())<li>@include('courses.icon', ['is' => 'work']){{ trans_choice(':count assignment or test|:count assignments and tests', $works->count()) }}</li>@endif
                    @if ($course->certificate)<li>@include('courses.icon', ['is' => 'award']){{ __('Certificate when you finish') }}</li>@endif
                </ul>
                @if ($programs->isNotEmpty())
                    <p class="note">{{ __('It is also part of:') }} @foreach ($programs as $program)<a href="{{ url('/programs/'.$program->slug) }}">{{ $program->shown('title') }}</a>@if (! $loop->last), @endif @endforeach</p>
                @endif
            </aside>
        </div>
    </div>
</x-templated>
