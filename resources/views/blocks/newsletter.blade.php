@if ($ready)
    @include('newsletter.form')
@elseif ($editing)
    <p><a href="{{ url('/admin/settings?tab=newsletter') }}">{{ __('Connect your email service under Settings, Newsletter, and the sign-up shows here.') }}</a></p>
@endif
