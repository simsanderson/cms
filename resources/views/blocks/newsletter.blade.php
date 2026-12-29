@if ($ready)
    @include('newsletter.form')
@elseif ($editing)
    <p>{{ __('Connect your email service under Settings, Newsletter, and the sign-up shows here.') }}</p>
@endif
