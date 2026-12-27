@if ($product)
    <p class="price price-large">
        @if ($product->was_price)<s>{{ \App\Support\Money::show($product->was_price) }}</s>@endif
        {{ $product->priceLabel() }}
    </p>
    @if ($product->variants->isNotEmpty())
        <ul class="choices">
            @foreach ($product->variants as $choice)
                <li><span>{{ \App\Support\Own::t($choice->name) }}</span> <span>{{ \App\Support\Money::show($choice->price ?? $product->price) }}@if ($choice->stock === 0) · {{ __('Sold out') }}@endif</span></li>
            @endforeach
        </ul>
    @elseif ($product->soldOut())
        <p>{{ __('Sold out') }}</p>
    @endif
    @if ($product->kind === 'download')<p class="date">{{ __('A file to download') }}</p>@endif
@endif
