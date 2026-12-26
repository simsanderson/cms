<x-site :title="__('Create account')">
    <h1>{{ __('Thank you') }}</h1>
    @if ($number)
        <p><strong>{{ __('Your number is :number.', ['number' => $number]) }}</strong></p>
    @endif
    @if ($open)
        <p>{{ __('Your account is ready.') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
    @else
        <p>{{ __('Your email is confirmed. Someone here will look at your account, and we will email you when it is approved.') }}</p>
    @endif
</x-site>
