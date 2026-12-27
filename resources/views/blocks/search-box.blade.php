<form class="search" role="search" action="{{ url('/search') }}">
    <input type="search" name="q" value="{{ $words }}" maxlength="100" required aria-label="{{ __('Search this site') }}" placeholder="{{ __('Search this site') }}">
    <button>{{ __('Search') }}</button>
</form>
