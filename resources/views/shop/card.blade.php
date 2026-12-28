<li>
    <a href="{{ url('shop/'.$product->slug) }}">
        @if ($product->image)<img src="{{ $product->image->thumb_url ?? $product->image->url }}" alt="" loading="lazy">@endif
        <span class="shop-name">{{ $product->shown('title') }}</span>
    </a>
    <p class="price">{{ $product->priceLabel() }}@if ($product->soldOut()) · {{ __('Sold out') }}@endif</p>
    @if ($product->shown('excerpt'))<p>{{ $product->shown('excerpt') }}</p>@endif
</li>
