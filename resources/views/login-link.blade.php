<x-templated type="register" :title="__('Sign in')">
    <div class="form signin">
        @if ($works)
            <form method="post" action="{{ url('/login/link/'.$token) }}">
                @csrf
                <p>{{ __('Press to finish signing in.') }}</p>
                <button type="submit">{{ __('Sign in') }}</button>
            </form>
        @else
            <p>{{ __('That link has expired or does not match. Ask for a new one.') }}</p>
            <p><a href="{{ url('/login') }}">{{ __('Sign in') }}</a></p>
        @endif
    </div>
</x-templated>
