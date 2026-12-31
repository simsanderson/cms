@if (session('newsletter'))
    <p role="status">{{ session('newsletter') }}</p>
@else
    <form method="post" action="{{ url('newsletter') }}" class="form">
        @csrf
        <p><label>{{ __('First name') }} <input name="name" maxlength="50" autocomplete="given-name" value="{{ old('name') }}"></label></p>
        <p><label>{{ __('Email') }} <input type="email" name="email" maxlength="50" required autocomplete="email" value="{{ old('email') }}"></label></p>
        @error('email')<p role="alert">{{ $message }}</p>@enderror
        <div class="hp" aria-hidden="true"><input type="text" name="website" tabindex="-1" autocomplete="off"></div>
        <x-captcha />
        <p><button>{{ __('Sign up') }}</button></p>
    </form>
@endif
