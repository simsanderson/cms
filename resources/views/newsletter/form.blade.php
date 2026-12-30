@if (session('newsletter'))
    <p role="status">{{ session('newsletter') }}</p>
@else
    <form method="post" action="{{ url('newsletter') }}" class="form">
        @csrf
        <p><label>{{ __('First name') }} <input name="name" maxlength="50" autocomplete="given-name"></label></p>
        <p><label>{{ __('Email') }} <input type="email" name="email" maxlength="50" required autocomplete="email"></label></p>
        @error('email')<p role="alert">{{ $message }}</p>@enderror
        <p class="sr"><label>Website <input name="website" tabindex="-1" autocomplete="off"></label></p>
        <x-captcha />
        <p><button>{{ __('Sign up') }}</button></p>
    </form>
@endif
