<x-site :title="__('Newsletter')">
    <h1>{{ __('Newsletter') }}</h1>
    @if ($done)
        <p role="status">{{ __('You are on the list.') }}</p>
    @else
        @if ($problem)<p role="alert">{{ $problem }}</p>@endif
        <form method="post" action="{{ url('newsletter/confirm') }}">
            @csrf
            <input type="hidden" name="t" value="{{ $token }}">
            <p><button>{{ __('Join the list') }}</button></p>
        </form>
    @endif
</x-site>
