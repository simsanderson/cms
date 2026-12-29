<x-templated :edit="'/admin/work/'.$work->id.'/edit'" type="course" :title="$work->shown('title')">
    @include('courses.styles')
    @php($o = \App\Support\Outline::for($course, auth()->user()))
    <div class="learn">
    @include('courses.side', ['on' => $work->id])
    <div class="stage lesson form">
        <p><a href="{{ url('/courses/'.$course->slug) }}">{{ $course->shown('title') }}</a> · {{ $work->kind === 'test' ? __('Test') : __('Assignment') }}</p>
        {!! \App\Support\Html::clean($work->shown('body')) !!}
        @if ($work->kind === 'test')
            <p class="note">{{ __('You need :mark% to pass.', ['mark' => $work->pass_mark]) }}@if ($work->attempts) {{ __('Times you may take it: :number', ['number' => $work->attempts]) }}@endif</p>
        @endif

        @foreach ($handed as $one)
            <section class="handed card-box">
                <h2>{{ $one->statusLabel() }}@if ($one->score !== null) · {{ $one->score }}%@endif</h2>
                <p class="note">{{ $one->created_at->translatedFormat('j F Y') }}</p>
                @if ($one->comment)<p><strong>{{ __('Comment:') }}</strong> {!! nl2br(e($one->comment)) !!}</p>@endif
                @if ($loop->first)
                    @if ($one->text)<p>{!! nl2br(e($one->text)) !!}</p>@endif
                    @if ($one->file)<p><a href="{{ url('/my-work/'.$one->id.'/file') }}">{{ $one->file_name }}</a></p>@endif
                    @if ($one->answers)
                        <ol>
                            @foreach ($one->answers as $answer)
                                {{-- Which answer is right is never said, so a test can be taken again. --}}
                                <li>{{ \App\Support\Own::t($answer['q']) }}@if ($answer['ok'] !== null) — <strong>{{ $answer['ok'] ? __('Right') : __('Wrong') }}</strong>@endif</li>
                            @endforeach
                        </ol>
                    @endif
                @endif
            </section>
        @endforeach

        @guest<p><a href="{{ route('login') }}">{{ __('Sign in to hand this in.') }}</a></p>@endguest

        @if ($takes)
            <form method="post" action="{{ url('/courses/'.$course->slug.'/work/'.$work->id) }}" enctype="multipart/form-data">
                @csrf
                @if ($errors->any())<div class="errors" role="alert">@foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach</div>@endif
                @if ($work->kind === 'test')
                    @foreach ($work->questions ?? [] as $question)
                        <fieldset>
                            <legend>{{ $loop->iteration }}. {{ \App\Support\Own::t($question['q']) }}</legend>
                            @php($name = 'a['.$question['id'].']')
                            @php($was = old('a.'.$question['id']))
                            @if (in_array($question['type'], ['one', 'many'], true))
                                @foreach ($question['options'] as $i => $option)
                                    <label class="check"><input type="{{ $question['type'] === 'one' ? 'radio' : 'checkbox' }}" name="{{ $name }}{{ $question['type'] === 'many' ? '[]' : '' }}" value="{{ $i }}" @checked(in_array((string) $i, array_map('strval', (array) $was), true))> {{ \App\Support\Own::t($option) }}</label>
                                @endforeach
                            @elseif ($question['type'] === 'text')
                                <input type="text" name="{{ $name }}" value="{{ $was }}" maxlength="500" aria-label="{{ __('Your answer') }}">
                            @else
                                <textarea name="{{ $name }}" rows="6" maxlength="20000" aria-label="{{ __('Your answer') }}">{{ $was }}</textarea>
                            @endif
                        </fieldset>
                    @endforeach
                @else
                    <label for="text">{{ __('Your answer') }}</label>
                    <textarea id="text" name="text" rows="10" maxlength="100000">{{ old('text') }}</textarea>
                    <label for="file">{{ __('A file, if you need one') }}</label>
                    <input id="file" type="file" name="file">
                @endif
                <button type="submit">{{ __('Hand in') }}</button>
            </form>
        @endif
    </div>
    </div>
</x-templated>
