<x-templated type="register" :title="__('Sign in')">
    <div class="form signin">
        @if (session('status'))<p class="sent" role="status">{{ session('status') }}</p>@endif
        <form method="post" action="{{ url('/admin/login') }}">
            @csrf
            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            <label for="email">{{ \App\Support\MemberNumber::settings()['on'] ? __('Email or member number') : __('Email') }}</label>
            <input id="email" name="email" type="{{ \App\Support\MemberNumber::settings()['on'] ? 'text' : 'email' }}" required autocomplete="username" autofocus value="{{ old('email') }}">
            <label for="password">{{ __('Password') }}</label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <label class="check"><input type="checkbox" name="remember" value="1"> {{ __('Remember me') }}</label>
            <x-captcha />
            <button type="submit">{{ __('Sign in') }}</button>
        </form>
        @if (\App\Services\MailConfig::ready())
            <details style="margin-block: var(--space-4)">
                <summary>{{ __('Email me a link to sign in instead') }}</summary>
                <form method="post" action="{{ url('/login/link') }}">
                    @csrf
                    <label for="link-email">{{ __('Email') }}</label>
                    <input id="link-email" name="email" type="email" required autocomplete="email">
                    <x-captcha />
                    <button type="submit">{{ __('Send the link') }}</button>
                </form>
            </details>
        @endif
        <p><a href="{{ url('/admin/forgot-password') }}">{{ __('Forgot your password?') }}</a></p>
        @if (\App\Support\Registration::allowed())<p><a href="{{ url('/register') }}">{{ __('Create account') }}</a></p>@endif
    </div>
</x-templated>
