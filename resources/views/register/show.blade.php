<x-templated type="register" :title="__('Create account')">
    @if (session('register_sent'))
        <div class="form"><p class="sent" role="status">{{ __('Check your email. We have sent you a link to finish.') }}</p></div>
    @else
        @include('register.fields')
    @endif
</x-templated>
