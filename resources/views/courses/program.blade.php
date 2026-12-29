<x-templated :edit="'/admin/programs/'.$program->id.'/edit'" type="course" :title="$program->shown('title')">
    <div class="lesson">
        @if (! $program->published)<p class="note">{{ __('Draft: only editors can see this page.') }}</p>@endif
        @if ($first)
            <p role="status">{{ __('Finish this program first:') }} <a href="{{ url('/programs/'.$first->slug) }}">{{ $first->shown('title') }}</a></p>
        @endif
        {!! \App\Support\Html::clean($program->shown('body')) !!}
        @include('courses.enroll', ['what' => $program, 'path' => '/programs/'.$program->slug])
        @if ($courses->isEmpty())
            <p>{{ __('There are no courses in this program yet.') }}</p>
        @else
            <h2>{{ __('Courses') }}</h2>
            @if ($finished)
                <p class="sent">{{ __('You have finished this program.') }}</p>
            @elseif ($complete->isNotEmpty())
                @include('courses.styles')
                @include('courses.bar', ['progress' => (object) ['done' => $complete->count(), 'of' => $courses->count()]])
                <p class="sent">{{ __('You have completed :done of :total courses.', ['done' => $complete->count(), 'total' => $courses->count()]) }}</p>
            @endif
            <ol class="shop course-cards">
                @foreach ($courses as $course)
                    <li><a href="{{ url('/courses/'.$course->slug) }}">@if ($course->image)<img src="{{ $course->image->url }}" alt="" loading="lazy">@endif<span class="shop-name">{{ $course->shown('title') }}</span></a>@if ($complete->contains($course->id)) <span aria-label="{{ __('Finished') }}">✓</span>@endif</li>
                @endforeach
            </ol>
        @endif
        <p><a href="{{ url('/programs') }}">{{ __('All programs') }}</a></p>
    </div>
</x-templated>
