<x-site :title="__('Confirm your email')">
    <h1>{{ __('Confirm your email') }}</h1>
    <div class="form">
        <form method="post" action="{{ request()->fullUrl() }}">
            @csrf
            @if ($errors->any())
                <ul class="errors" role="alert">
                    @foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach
                </ul>
            @endif
            <p>{{ $user->email }}</p>
            <label for="password">{{ __('The password you chose') }}</label>
            <input id="password" name="password" type="password" required autocomplete="current-password">
            <button type="submit">{{ __('Confirm') }}</button>
        </form>
    </div>
</x-site>
