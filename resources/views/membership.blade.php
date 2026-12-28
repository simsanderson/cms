<x-templated type="account" :title="__('Membership')">
    <div class="form">
        @if (session('joined'))<p class="sent" role="status">{{ __('You have joined.') }}</p>@endif
        @if ($levels->isEmpty())
            <p>{{ __('There are no memberships to join just now.') }}</p>
        @endif
        @foreach ($levels as $one)
            @include('partials.join', ['level' => $one->level, 'mine' => $one->mine, 'offered' => $one->offered])
        @endforeach
        @guest
            <p>{{ __('Already a member?') }} <a href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
        @endguest
    </div>
</x-templated>
