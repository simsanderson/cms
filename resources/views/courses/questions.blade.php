@auth
    @php($asked = \App\Models\CourseQuestion::with('replies')->where('course_id', $course->id)->where('user_id', auth()->id())->whereNull('parent_id')->latest()->get())
    <details class="form notes" id="questions" @if ($asked->isNotEmpty() || session('question_sent') || $errors->has('question')) open @endif>
        <summary>{{ __('Questions about this course') }}</summary>
        <p class="note">{{ __('Only you and the staff can see these.') }}</p>
        @if (session('question_sent'))<p class="sent" role="status">{{ __('Sent. You are told when it is answered.') }}</p>@endif
        @foreach ($asked as $one)
            <div class="card-box">
                <p style="white-space:pre-wrap">{{ $one->body }}</p>
                <p class="note">{{ $one->created_at->translatedFormat('j F Y') }}</p>
                @foreach ($one->replies as $reply)
                    <p style="white-space:pre-wrap"><strong>{{ $reply->name }}:</strong> {{ $reply->body }}</p>
                @endforeach
                <details>
                    <summary>{{ __('Write back') }}</summary>
                    <form method="post" action="{{ url('/courses/'.$course->slug.'/questions') }}">
                        @csrf
                        <input type="hidden" name="under" value="{{ $one->id }}">
                        @isset($lesson)<input type="hidden" name="lesson" value="{{ $lesson->id }}">@endisset
                        <textarea name="question" rows="3" maxlength="5000" required aria-label="{{ __('Write back') }}"></textarea>
                        <button type="submit">{{ __('Send') }}</button>
                    </form>
                </details>
            </div>
        @endforeach
        <form method="post" action="{{ url('/courses/'.$course->slug.'/questions') }}">
            @csrf
            @isset($lesson)<input type="hidden" name="lesson" value="{{ $lesson->id }}">@endisset
            <label for="question">{{ __('Ask a question') }}</label>
            <textarea id="question" name="question" rows="4" maxlength="5000" required></textarea>
            @error('question')<p class="errors" role="alert">{{ $message }}</p>@enderror
            <button type="submit">{{ __('Send') }}</button>
        </form>
    </details>
@endauth
