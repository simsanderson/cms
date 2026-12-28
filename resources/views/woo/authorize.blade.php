<x-site :title="__('Connect a shipping service')" :draft="false">
    <h1>{{ __('Connect a shipping service') }}</h1>
    <div class="form">
        @if ($asked === null)
            <p class="errors" role="alert">{{ __('This request did not come from Pirate Ship, so nothing was connected.') }}</p>
        @else
            <p>{{ __('“:name” asks to see the orders to be sent, with names, addresses, emails and phone numbers, and to mark them as sent.', ['name' => $asked['app_name']]) }}</p>
            <p>{{ __('The keys go to :host. Say yes only if you started this yourself, just now.', ['host' => parse_url($asked['callback_url'], PHP_URL_HOST)]) }}</p>
            <form method="post" action="{{ url('/wc-auth/v1/authorize') }}">
                @csrf
                @foreach ($asked as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <button type="submit" name="yes" value="1">{{ __('Allow') }}</button>
                <button type="submit" class="plain" name="yes" value="0">{{ __('Do not allow') }}</button>
            </form>
        @endif
    </div>
</x-site>
