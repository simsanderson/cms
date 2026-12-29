<li @class(['work', 'done' => $one->passed, 'shut' => $one->shut, 'here' => $one->work->id === ($on ?? null)])>
    @if ($one->shut)<span class="row">@else<a class="row" href="{{ url('/courses/'.$course->slug.'/work/'.$one->work->id) }}" @if ($one->work->id === ($on ?? null)) aria-current="page" @endif>@endif
        <span class="state">@include('courses.icon', ['is' => $one->passed ? 'done' : ($one->shut ? 'locked' : 'work')])</span>
        <span class="what">{{ $one->work->kind === 'test' ? __('Test') : __('Assignment') }}: {{ $one->work->shown('title') }}</span>
        @if ($one->mine)<span class="length">{{ $one->mine->statusLabel() }}</span>@endif
    @if ($one->shut)</span>@else</a>@endif
</li>
