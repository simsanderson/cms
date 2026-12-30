{{-- A heading put first among the questions stands above the name. --}}
@php($lead = ($questions[0]['type'] ?? null) === 'heading' ? array_shift($questions) : null)
<div class="form signup">
    <form method="post" action="{{ url('/register') }}" enctype="multipart/form-data">
        @csrf
        <input type="hidden" name="hp_at" value="{{ \Illuminate\Support\Facades\Crypt::encryptString((string) now()->timestamp) }}">
        <div class="hp" aria-hidden="true"><input type="text" name="hp_web" tabindex="-1" autocomplete="off"></div>
        @if ($errors->any())
            <ul class="errors" role="alert">
                @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        <div class="asks">
            @if ($lead)<h3 class="ask">{{ \App\Support\Own::t($lead['label']) }}</h3>@endif
            <div class="ask half">
                <label for="name">{{ __('Name') }}</label>
                <input id="name" name="name" type="text" required maxlength="120" autocomplete="name" value="{{ old('name') }}">
            </div>
            <div class="ask half">
                <label for="email">{{ __('Email') }}</label>
                <input id="email" name="email" type="email" required maxlength="255" autocomplete="email" value="{{ old('email') }}">
            </div>
        </div>
        @include('partials.questions', ['fields' => $questions, 'prefix' => 'signup', 'mine' => true])
        <div class="asks">
            <div class="ask half">
                <label for="password">{{ __('Password') }}</label>
                <input id="password" name="password" type="password" required minlength="12" autocomplete="new-password">
            </div>
            <div class="ask half">
                <label for="password_confirmation">{{ __('The same password again') }}</label>
                <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            </div>
        </div>
        <p class="note">{{ __('12 characters or more.') }}</p>
        <x-captcha />
        <button type="submit">{{ __('Create account') }}</button>
    </form>
</div>
