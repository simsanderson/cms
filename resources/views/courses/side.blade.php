{{-- The course's contents beside what is being studied; folded away on a narrow screen. --}}
<details class="side">
    <summary><span>{{ __('Course contents') }}</span>@if ($o->progress)<span class="length">{{ $o->progress->done + $o->progress->passed }}/{{ $o->progress->of + $o->progress->works }}</span>@endif</summary>
    <p class="side-course"><a href="{{ url('/courses/'.$course->slug) }}">{{ $course->shown('title') }}</a></p>
    @if ($o->progress)@include('courses.bar', ['progress' => $o->progress])@endif
    @include('courses.curriculum')
    @if ($o->certificate)<p class="side-award">@include('courses.icon', ['is' => 'award'])<a href="{{ $o->certificate->url() }}">{{ __('See your certificate') }}</a></p>@endif
</details>
<script>
    (() => {
        const side = document.currentScript.previousElementSibling, wide = matchMedia('(min-width: 60rem)');
        const fit = () => { side.open = wide.matches; };
        wide.addEventListener('change', fit);
        fit();
        if (wide.matches) side.querySelector('[aria-current]')?.scrollIntoView({ block: 'nearest' });
        scrollTo(0, 0);
    })();
</script>
