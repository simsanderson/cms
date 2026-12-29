<x-templated type="register" :title="__('Make your account')">
    <div class="form">
        <form method="post" action="{{ request()->fullUrl() }}" enctype="multipart/form-data">
            @csrf
            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            <p>{{ $user->email }}</p>
            <label for="name">{{ __('Name') }}</label>
            <input id="name" name="name" value="{{ old('name', $user->name) }}" required maxlength="120" autocomplete="name">
            @include('partials.questions', ['fields' => $questions, 'prefix' => 'signup', 'mine' => true])
            <label for="password">{{ __('Password') }}</label>
            <input id="password" name="password" type="password" required autocomplete="new-password">
            <label for="password_confirmation">{{ __('The same password again') }}</label>
            <input id="password_confirmation" name="password_confirmation" type="password" required autocomplete="new-password">
            <button type="submit">{{ __('Make my account') }}</button>
        </form>
    </div>
</x-templated>
