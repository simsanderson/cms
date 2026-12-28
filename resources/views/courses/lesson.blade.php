<x-templated type="course" :title="$lesson->shown('title')">
    <div class="lesson">
        <p><a href="{{ url('/courses/'.$course->slug) }}">{{ $course->shown('title') }}</a> · {{ __('Lesson :number of :total', ['number' => $lessons->search(fn ($one) => $one->id === $lesson->id) + 1, 'total' => $lessons->count()]) }}</p>
        @php($file = fn ($media) => url('/courses/'.$course->slug.'/'.$lesson->id.'/file/'.$media->id))
        @if ($embed = \App\Support\VideoLink::embed($lesson->video_url))
            <iframe src="{{ $embed }}" title="{{ $lesson->shown('title') }}" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
        @endif
        @if ($lesson->video)
            <video controls preload="metadata" src="{{ $file($lesson->video) }}" aria-label="{{ $lesson->shown('title') }}"></video>
        @endif
        @if ($lesson->audio)
            <audio controls preload="metadata" src="{{ $file($lesson->audio) }}" aria-label="{{ $lesson->shown('title') }}"></audio>
        @endif
        {!! \App\Support\Html::clean($lesson->shown('body')) !!}
        @if (($documents = $lesson->documents())->isNotEmpty())
            <h2>{{ __('Documents and resources') }}</h2>
            <ul>
                @foreach ($documents as $one)
                    <li><a href="{{ $file($one) }}">{{ $one->title ?: $one->name }}</a> <span class="note">{{ strtoupper($one->ext) }}</span></li>
                @endforeach
            </ul>
        @endif
        @foreach ($works as $one)
            <p><a class="due" href="{{ url('/courses/'.$course->slug.'/work/'.$one->id) }}">{{ $one->kind === 'test' ? __('Test') : __('Assignment') }}: {{ $one->shown('title') }}</a></p>
        @endforeach
        @auth
            <form method="post" action="{{ url('/courses/'.$course->slug.'/'.$lesson->id.'/finished') }}" class="form">
                @csrf
                @if ($done->contains($lesson->id))
                    <p class="sent">✓ {{ __('You have finished this lesson.') }}</p>
                    <input type="hidden" name="done" value="0">
                    <button type="submit">{{ __('Mark as not finished') }}</button>
                @else
                    <input type="hidden" name="done" value="1">
                    <button type="submit">{{ __('Mark as finished') }}</button>
                @endif
            </form>
        @endauth
        <nav class="turn" aria-label="{{ __('Lessons') }}">
            @if ($before)<a rel="prev" href="{{ url('/courses/'.$course->slug.'/'.$before->id) }}">← {{ $before->shown('title') }}</a>@endif
            @if ($after)<a rel="next" href="{{ url('/courses/'.$course->slug.'/'.$after->id) }}">{{ $after->shown('title') }} →</a>@endif
        </nav>
        <details>
            <summary>{{ __('All lessons in this course') }}</summary>
            <ol>
                @foreach ($lessons as $one)
                    <li><a href="{{ url('/courses/'.$course->slug.'/'.$one->id) }}" @if ($one->id === $lesson->id) aria-current="page" @endif>{{ $one->shown('title') }}</a>@if ($done->contains($one->id)) <span aria-label="{{ __('Finished') }}">✓</span>@endif</li>
                @endforeach
            </ol>
        </details>
    </div>
</x-templated>
