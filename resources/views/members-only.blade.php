<x-templated type="account" :title="$title">
    <div class="form">
        @if ($excerpt)<p>{{ $excerpt }}</p>@endif
        <p class="note">{{ __('This is for members. Join to read or watch it.') }}</p>
        @foreach ($levels as $level)
            @include('partials.join', ['level' => $level, 'mine' => null, 'offered' => true])
        @endforeach
        @guest
            <p>{{ __('Already a member?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
        @endguest
    </div>
</x-templated>
