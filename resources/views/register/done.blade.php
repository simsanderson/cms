<x-site :title="__('Create account')">
    <h1>{{ __('Thank you') }}</h1>
    @if ($number)
        <p><strong>{{ __('Your number is :number.', ['number' => $number]) }}</strong></p>
    @endif
    @if ($open)
        <p style="white-space: pre-line">{{ $message }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
    @else
        <p style="white-space: pre-line">{{ $message }}</p>
    @endif
</x-site>
