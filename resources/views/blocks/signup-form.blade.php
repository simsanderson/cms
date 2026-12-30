@if (\App\Support\Registration::allowed())
    @guest
        @include('register.fields', ['questions' => \App\Support\MemberNumber::asking(\App\Support\Registration::questions())])
    @else
        <p>{{ __('You already have an account.') }} <a href="{{ url('/account') }}">{{ __('My account') }}</a></p>
    @endguest
@endif
