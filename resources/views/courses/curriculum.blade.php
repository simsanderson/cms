{{-- The lessons, each with the work that belongs to it, then the work of the course as a whole. $o is the Outline; $at and $on say what is open now. --}}
@php($row = function ($work) use ($o) {
    $mine = $o->handed->get($work->id);

    return (object) ['work' => $work, 'mine' => $mine, 'passed' => $mine?->status === 'passed', 'shut' => ! $o->open || ! empty($opensOn) || ($work->lesson_id && ! $o->may->contains($work->lesson_id))];
})
@php($part = null)
<ol class="curriculum">
    @foreach ($o->lessons as $lesson)
        @if ($lesson->part && $lesson->part !== $part)
            <li class="part">{{ \App\Support\Own::t($lesson->part) }}</li>
        @endif
        @php($part = $lesson->part)
        @php($done = $o->done->contains($lesson->id))
        @php($shut = ! $o->may->contains($lesson->id))
        <li @class(['done' => $done, 'shut' => $shut, 'here' => $lesson->id === ($at ?? null)])>
            @if ($shut)<span class="row">@else<a class="row" href="{{ url('/courses/'.$course->slug.'/'.$lesson->id) }}" @if ($lesson->id === ($at ?? null)) aria-current="page" @endif>@endif
                <span class="state">@include('courses.icon', ['is' => $done ? 'done' : ($shut ? 'locked' : \App\Support\Outline::kind($lesson))])</span>
                <span class="what">{{ $lesson->shown('title') }}</span>
                @if ($lesson->minutes)<span class="length">{{ \App\Support\Minutes::show($lesson->minutes) }}</span>@endif
                @if ($done)<span class="sr">{{ __('Finished') }}</span>@endif
            @if ($shut)</span>@else</a>@endif
        </li>
        @foreach ($o->works->where('lesson_id', $lesson->id) as $work)
            @include('courses.work-row', ['one' => $row($work)])
        @endforeach
    @endforeach
    @foreach ($o->works->filter(fn ($work) => ! $o->lessons->contains('id', $work->lesson_id)) as $work)
        @include('courses.work-row', ['one' => $row($work)])
    @endforeach
</ol>
