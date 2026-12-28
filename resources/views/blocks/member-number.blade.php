@auth
    <a class="member-number" href="{{ url('/account') }}">{{ __('My account') }}@if (auth()->user()->number) · <span title="{{ __('Your member number') }}">{{ auth()->user()->number }}</span>@endif</a>
@endauth
