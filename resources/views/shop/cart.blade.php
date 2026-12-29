<x-templated type="cart" :title="__('Cart')">
    <div class="form">
        @error('cart')<p class="errors" role="alert">{{ $message }}</p>@enderror
        @if ($lines->isEmpty())
            <p>{{ __('Your cart is empty.') }}</p>
        @else
            <form method="post" action="{{ url('/cart/update') }}">
                @csrf
                {{-- First, so that Enter in a number updates and removes nothing. --}}
                <button type="submit" class="hp" tabindex="-1">{{ __('Update') }}</button>
                <ul class="cart">
                    @foreach ($lines as $line)
                        <li>
                            <span class="cart-what"><a href="{{ url('shop/'.$line->product->slug) }}">{{ $line->product->shown('title') }}</a>@if ($line->choice) ({{ \App\Support\Own::t($line->choice->name) }})@endif</span>
                            @if ($line->kind === 'physical')
                                <input type="number" name="quantity[{{ $line->key }}]" value="{{ $line->quantity }}" min="0" max="{{ \App\Support\Cart::MOST }}" aria-label="{{ __('How many') }}: {{ $line->product->shown('title') }}">
                            @endif
                            <span>{{ \App\Support\Money::show($line->price * $line->quantity) }}</span>
                            <button type="submit" class="plain" name="remove" value="{{ $line->key }}">{{ __('Remove') }}</button>
                        </li>
                    @endforeach
                </ul>
                <label for="code">{{ __('Discount code') }}</label>
                <input id="code" name="code" maxlength="40" autocomplete="off" value="{{ old('code', $code?->code) }}">
                @error('code')<p class="errors" role="alert">{{ $message }}</p>@enderror
                @if ($off)<p>{{ __('Code :code', ['code' => $code->code]) }}: -{{ \App\Support\Money::show($off) }}</p>@endif
                @if ($code?->free_shipping)<p>{{ __('Code :code', ['code' => $code->code]) }}: {{ __('Free shipping') }}</p>@endif
                <p class="price">{{ __('Total: :total', ['total' => \App\Support\Money::show($lines->sum(fn ($line) => $line->price * $line->quantity) - $off)]) }}</p>
                <button type="submit">{{ __('Update') }}</button>
                <a class="button" href="{{ url('/checkout') }}">{{ __('Check out') }}</a>
            </form>
        @endif
    </div>
    <p><a href="{{ url('/shop') }}">{{ __('Back to the shop') }}</a></p>
</x-templated>
