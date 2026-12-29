<x-templated type="register" :title="__('Create account')">
    <div class="form">
        @if (session('register_sent'))
            <p class="sent" role="status">{{ __('Check your email. We have sent you a link to finish.') }}</p>
        @else
            <form method="post" action="{{ url('/register') }}" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="hp_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->timestamp) }}">
                <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
                @if ($errors->any())
                    <ul class="errors" role="alert">
                        @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                    </ul>
                @endif
                <label for="name">{{ __('Name') }}</label>
                <input id="name" name="name" type="text" required maxlength="120" autocomplete="name" value="{{ old('name') }}">
                <label for="email">{{ __('Email') }}</label>
                <input id="email" name="email" type="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}">
                @include('partials.questions', ['fields' => $questions, 'prefix' => 'signup', 'mine' => true])
                <label for="password">{{ __('Password') }}</label>
                <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
                <p class="note">{{ __('12 characters or more.') }}</p>
                <label for="password_confirmation">{{ __('The same password again') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
                <button type="submit">{{ __('Create account') }}</button>
            </form>
        @endif
    </div>
</x-templated>
