{{-- What a course or program costs, and the way in. $what is one of them; $path its address. --}}
@php($enrollment = app(\App\Services\Enrollment::class))
@php($mine = $enrollment->of($what, auth()->user()))
@if ($mine)
    <p class="note">{{ $mine->ends_at ? __('You are enrolled until :date.', ['date' => $mine->ends_at->translatedFormat('j F Y')]) : __('You are enrolled.') }}</p>
@elseif ($what->price !== null && $what->published && ! (auth()->user() && $enrollment->has($what, auth()->user())))
    <div class="enroll form">
        <p class="price">{{ $what->price === 0 ? __('Free') : \App\Support\Money::show($what->price) }} · {{ $what->months ? __('Open for :months months', ['months' => $what->months]) : __('Open for good') }}</p>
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
    </div>
@endif
