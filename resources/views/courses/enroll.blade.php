{{-- What a course or program costs, and the way in. $what is one of them; $path its address. --}}
@php($enrollment = app(\App\Services\Enrollment::class))
@php($mine = $enrollment->of($what, auth()->user()))
@php($earned = auth()->user() ? \App\Models\Certificate::where('user_id', auth()->id())->where($what instanceof \App\Models\Course ? 'course_id' : 'program_id', $what->id)->whereNull('withdrawn_at')->first() : null)
@if ($earned)<p class="sent"><a href="{{ $earned->url() }}">{{ __('See your certificate') }}</a></p>@endif
@if ($mine)
    <p class="note">{{ $mine->ends_at ? __('You are enrolled until :date.', ['date' => $mine->ends_at->translatedFormat('j F Y')]) : __('You are enrolled.') }}</p>
@elseif ($what->price !== null && $what->published && ! (auth()->user() && $enrollment->has($what, auth()->user())))
    <div class="enroll form">
        <p class="price">{{ $what->price === 0 ? __('Free') : \App\Support\Money::show($what->price) }} · {{ $what->months ? __('Open for :months months', ['months' => $what->months]) : __('Open for good') }}</p>
        @if ($what instanceof \App\Models\Program && $what->payments && $what->payment_amount && $what->price > 0)
            <p class="note">{{ __('Or :count monthly payments of :amount', ['count' => $what->payments, 'amount' => \App\Support\Money::show($what->payment_amount)]) }}</p>
        @endif
        @if ($what->approval)
            @php($asked = auth()->user() ? $enrollment->application($what, auth()->user()) : null)
            @guest
                <p><a class="due" href="{{ url($path.'/apply') }}">{{ __('Sign in to apply') }}</a></p>
            @elseif ($asked?->status === 'waiting')
                <p class="sent">{{ __('You have applied. We will write to you with the answer.') }}</p>
            @elseif ($asked?->status !== 'approved')
                @if ($asked)<p class="note">{{ __('Your last application was not approved.') }}</p>@endif
                <form method="post" action="{{ url($path.'/apply') }}">
                    @csrf
                    <label for="note">{{ __('Anything you would like us to know (optional)') }}</label>
                    <textarea id="note" name="note" rows="5" maxlength="5000">{{ old('note') }}</textarea>
                    <button type="submit">{{ __('Apply') }}</button>
                </form>
            @elseif ($enrollment->offered($what, auth()->user()))
                <p class="sent">{{ __('You are approved.') }}</p>
                <form method="post" action="{{ url($path.'/enroll') }}">
                    @csrf
                    <button type="submit">{{ __('Enroll') }}</button>
                </form>
            @endif
        @else
            @guest
                <p><a class="due" href="{{ url($path.'/enroll') }}">{{ __('Sign in to enroll') }}</a></p>
            @else
                @if ($enrollment->offered($what, auth()->user()))
                    <form method="post" action="{{ url($path.'/enroll') }}">
                        @csrf
                        <button type="submit">{{ __('Enroll') }}</button>
                    </form>
                @endif
            @endguest
        @endif
    </div>
@endif
