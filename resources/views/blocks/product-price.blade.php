@if ($product)
    <p class="price price-large">
        @if ($product->was_price)<s>{{ \App\Support\Money::show($product->was_price) }}</s>@endif
        {{ $product->priceLabel() }}
    </p>
    @if ($product->kind === 'download')<p class="date">{{ __('A file to download') }}</p>@endif
    @if ($product->soldOut())
        <p>{{ __('Sold out') }}</p>
    @elseif (! (new \App\Support\Audience(auth()->user()))->allows($product->audience) && ! auth()->user()?->role->managesUsers())
        @guest
            <p><a href="{{ route('login') }}">{{ __('Sign in to buy this') }}</a></p>
        @else
            <p>{{ __('Your account cannot buy this.') }}</p>
        @endguest
    @elseif ($product->published)
        <div class="form">
            <form method="post" action="{{ url('/cart') }}">
                @csrf
                <input type="hidden" name="product" value="{{ $product->id }}">
                @error('cart')<p class="errors" role="alert">{{ $message }}</p>@enderror
                @if ($product->variants->isNotEmpty())
                    <label for="choice">{{ __('Choose one') }}</label>
                    <select id="choice" name="choice" required>
                        @foreach ($product->variants as $choice)
                            <option value="{{ $choice->id }}" @disabled($choice->stock === 0)>{{ \App\Support\Own::t($choice->name) }} — {{ \App\Support\Money::show($choice->price ?? $product->price) }}@if ($choice->stock === 0) · {{ __('Sold out') }}@endif</option>
                        @endforeach
                    </select>
                @endif
                @if ($product->kind === 'physical')
                    <label for="quantity">{{ __('How many') }}</label>
                    <input id="quantity" type="number" name="quantity" value="1" min="1" max="{{ \App\Support\Cart::MOST }}">
                @endif
                <button type="submit">{{ __('Add to cart') }}</button>
            </form>
        </div>
    @endif
@endif
