@if (auth()->user()?->number)
    <span class="member-number" title="{{ __('Your member number') }}">{{ auth()->user()->number }}</span>
@endif
