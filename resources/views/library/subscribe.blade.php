@if ($access->open)
    @if ($access->until)<p class="note">{{ __('Open until :date', ['date' => $access->until->translatedFormat('j F Y')]) }}</p>@endif
@else
    <section class="library-join form">
        @if ($intro)<p>{{ \App\Support\Own::t($intro) }}</p>@endif
        @error('library')<p class="errors" role="alert">{{ $message }}</p>@enderror
        @if ($prices)
            <form method="post" action="{{ url('/library/subscribe') }}" class="library-prices">
                @csrf
                @isset($prices['month'])<button type="submit" name="every" value="month">{{ __('Subscribe for :price a month', ['price' => \App\Support\Money::show($prices['month'])]) }}</button>@endisset
                @isset($prices['year'])<button type="submit" name="every" value="year">{{ __('Subscribe for :price a year', ['price' => \App\Support\Money::show($prices['year'])]) }}</button>@endisset
            </form>
            <p class="note">{{ __('Charged again each time until you stop it, which you can do from My account.') }}</p>
        @endif
        @guest<p>{{ __('Already have the library?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>@endguest
    </section>
@endif
