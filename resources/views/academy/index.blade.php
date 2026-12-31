<x-templated type="account" :title="__('Classes')">
    @include('courses.styles')
    <div class="academy">
        @if (session('academy'))<p class="sent" role="status">{{ session('academy') }}</p>@endif
        <p><a href="{{ url('/academy/grades') }}">{{ __('My grades') }}</a> · <a href="{{ url('/academy/account') }}">{{ __('My tuition') }}</a></p>
        @forelse ($terms as $group)
            <section>
                <h2>{{ $group->term->name }}</h2>
                <p class="note">{{ $group->term->starts_on->translatedFormat('j F Y') }} – {{ $group->term->ends_on->translatedFormat('j F Y') }}
                    @if ($group->term->registration_opens && $group->term->registration_opens->gt(\App\Support\Today::date())) · {{ __('Registration opens :date', ['date' => $group->term->registration_opens->translatedFormat('j F Y')]) }}
                    @elseif ($group->term->registering() && $group->term->registration_closes) · {{ __('Register by :date', ['date' => $group->term->registration_closes->translatedFormat('j F Y')]) }}
                    @elseif (! $group->term->registering()) · {{ __('Registration is closed.') }}
                    @endif</p>
                <div class="class-grid">
                    @forelse ($group->classes as $one)
                        <article class="card-box class-card" id="class-{{ $one->class->id }}">
                            <h3>{{ $one->class->name() }}</h3>
                            <ul class="facts">
                                @if ($one->class->when())<li>{{ $one->class->when() }}</li>@endif
                                @if ($one->class->teacherNames())<li>{{ $one->class->teacherNames() }}</li>@endif
                                @if ($one->class->credits)<li>{{ __('Credits: :count', ['count' => $one->class->credits]) }}</li>@endif
                                @if ($one->class->requires)<li>{{ __('Must have finished: :course', ['course' => $one->class->requires->title]) }}</li>@endif
                                @if ($one->left !== null && ! $one->place)<li>{{ $one->left ? trans_choice(':count seat left|:count seats left', $one->left) : __('Full') }}</li>@endif
                            </ul>
                            @error('class'.$one->class->id)<p class="errors" role="alert">{{ $message }}</p>@enderror
                            @if ($one->place)
                                <p class="sent">{{ $one->place->statusLabel() }}@if ($one->ahead !== null) · {{ __('Ahead of you: :count', ['count' => $one->ahead]) }}@endif</p>
                                @if ($one->place->status === 'registered')<p><a class="big-button" href="{{ url('/courses/'.$one->class->course->slug) }}">{{ __('Open the course') }}</a></p>@endif
                                @if (! $one->class->released_at)
                                <details>
                                    <summary>{{ $one->place->status === 'waiting' ? __('Leave the waiting list') : __('Drop this class') }}</summary>
                                    <form method="post" action="{{ url('/academy/'.$one->class->id.'/drop') }}" class="form">
                                        @csrf
                                        <p class="note">{{ __('Your seat goes to the next person in line.') }}</p>
                                        <button type="submit">{{ __('Yes, drop it') }}</button>
                                    </form>
                                </details>
                                @endif
                            @elseif ($one->refusal)
                                <p class="note">{{ $one->refusal }}</p>
                            @else
                                <form method="post" action="{{ url('/academy/'.$one->class->id.'/register') }}" class="form">
                                    @csrf
                                    <button type="submit">{{ $one->left === 0 ? __('Join the waiting list') : __('Register') }}</button>
                                </form>
                            @endif
                        </article>
                    @empty
                        <p>{{ __('No classes are listed for this term yet.') }}</p>
                    @endforelse
                </div>
            </section>
        @empty
            <p>{{ __('No terms are open or coming.') }}</p>
        @endforelse
    </div>
    <style>
        .academy .class-grid { display: grid; gap: 1rem; grid-template-columns: repeat(auto-fill, minmax(min(100%, 18rem), 1fr)); margin-bottom: 2rem; }
        .academy .class-card { display: flex; flex-direction: column; gap: .5rem; margin: 0; padding: 1.25rem; }
        .academy .class-card h3 { margin: 0; }
        .academy .class-card .facts { margin: 0; }
        .academy .class-card > form, .academy .class-card > details, .academy .class-card > p:last-child { margin-top: auto; }
    </style>
</x-templated>
