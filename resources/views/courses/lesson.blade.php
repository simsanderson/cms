<x-templated :edit="'/admin/lessons/'.$lesson->id.'/edit'" type="lesson" :title="$lesson->shown('title')">
    @include('courses.styles')
    @php($o = \App\Support\Outline::for($course, auth()->user()))
    <div class="learn">
        @include('courses.side', ['at' => $lesson->id])
        <div class="stage lesson">
        <p class="note">{{ __('Lesson :number of :total', ['number' => $lessons->search(fn ($one) => $one->id === $lesson->id) + 1, 'total' => $lessons->count()]) }}@if ($lesson->minutes) · {{ \App\Support\Minutes::show($lesson->minutes) }}@endif</p>
        @php($file = fn ($media) => url('/courses/'.$course->slug.'/'.$lesson->id.'/file/'.$media->id))
        @if ($lesson->video || \App\Support\VideoLink::embed($lesson->video_url))<div class="player">@endif
        @if ($embed = \App\Support\VideoLink::embed($lesson->video_url))
            <iframe src="{{ $held ? $embed.(str_contains($embed, '?') ? '&' : '?').(str_contains($embed, 'youtube') ? 'enablejsapi=1&disablekb=1&origin='.urlencode(request()->getSchemeAndHttpHost()) : 'api=1') : $embed }}" @if ($held) data-watch @endif title="{{ $lesson->shown('title') }}" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>
        @endif
        @if ($lesson->video)
            <video controls preload="metadata" @if ($held) data-watch controlslist="nodownload" @endif src="{{ $file($lesson->video) }}" aria-label="{{ $lesson->shown('title') }}"></video>
        @endif
        @if ($lesson->video || \App\Support\VideoLink::embed($lesson->video_url))</div>@endif
        @if ($lesson->audio)
            <audio controls preload="metadata" src="{{ $file($lesson->audio) }}" aria-label="{{ $lesson->shown('title') }}"></audio>
        @endif
        @if (auth()->user()?->role->editsContent() && ($lesson->video || $lesson->video_url))
            <p class="note">{{ __('You are staff, so you can skip ahead in this video. Students cannot until they have watched it once.') }}</p>
        @endif
        {!! \App\Support\Html::clean($lesson->shown('body')) !!}
        @if (($documents = $lesson->documents())->isNotEmpty())
            <h2>{{ __('Documents and resources') }}</h2>
            <ul class="files">
                @foreach ($documents as $one)
                    <li class="card-box">
                        <div class="file-line"><span class="file-kind">{{ strtoupper($one->ext) }}</span><a href="{{ $file($one) }}">{{ $one->title ?: $one->name }}</a></div>
                        @if ($one->type === 'application/pdf')
                            <details @if ($loop->first && ! $lesson->video && ! $lesson->video_url) open @endif><summary>{{ __('Read it here') }}</summary><iframe src="{{ $file($one) }}" title="{{ $one->title ?: $one->name }}" loading="lazy"></iframe></details>
                        @endif
                    </li>
                @endforeach
            </ul>
        @endif
        @foreach ($works as $one)
            <p><a class="big-button" href="{{ url('/courses/'.$course->slug.'/work/'.$one->id) }}">{{ $one->kind === 'test' ? __('Test') : __('Assignment') }}: {{ $one->shown('title') }}</a></p>
        @endforeach
        @auth
            @php($note = \Illuminate\Support\Facades\DB::table('lesson_notes')->where('lesson_id', $lesson->id)->where('user_id', auth()->id())->value('body'))
            <details class="form notes" id="notes" @if ($note || session('note_saved')) open @endif>
                <summary>{{ __('My notes') }}</summary>
                <form method="post" action="{{ url('/courses/'.$course->slug.'/'.$lesson->id.'/note') }}">
                    @csrf
                    <label for="note">{{ __('Only you can see these.') }}</label>
                    <textarea id="note" name="note" rows="6" maxlength="20000">{{ $note }}</textarea>
                    @if (session('note_saved'))<p class="sent" role="status">{{ __('Saved') }}</p>@endif
                    <button type="submit">{{ __('Save note') }}</button>
                </form>
            </details>
        @endauth
        @include('courses.questions')
        <nav class="steps" aria-label="{{ __('Lessons') }}">
            @if ($before)<a class="prev" rel="prev" href="{{ url('/courses/'.$course->slug.'/'.$before->id) }}" title="{{ $before->shown('title') }}">← {{ __('Previous') }}</a>@else<span></span>@endif
            @auth
                <form method="post" action="{{ url('/courses/'.$course->slug.'/'.$lesson->id.'/finished') }}" class="form">
                    @csrf
                    @if ($done->contains($lesson->id))
                        <p class="sent">✓ {{ __('You have finished this lesson.') }}</p>
                        <input type="hidden" name="done" value="0">
                        <button type="submit">{{ __('Mark as not finished') }}</button>
                    @else
                        <input type="hidden" name="done" value="1">
                        @error('watch')<p class="errors" role="alert">{{ $message }}</p>@enderror
                        @if ($held)<p class="note" id="watch-first">{{ __('Watch the video to the end to finish this lesson.') }} {{ __('You can go back in it, but not skip ahead.') }}</p>@endif
                        <button type="submit" id="finish" @disabled($held)>{{ __('Mark as finished') }}</button>
                    @endif
                </form>
            @endauth
            @if ($after && $may->contains($after->id))<a class="next" rel="next" href="{{ url('/courses/'.$course->slug.'/'.$after->id) }}" title="{{ $after->shown('title') }}">{{ __('Next') }} →</a>@else<span></span>@endif
        </nav>
        @if ($held)
            @include('courses.watch', ['at' => $at, 'save' => auth()->check() ? url('/courses/'.$course->slug.'/'.$lesson->id.'/watched') : null])
        @endif
        </div>
    </div>
</x-templated>
