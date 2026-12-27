@if ($products)
    @if (count($categories) > 0)
        <nav class="shop-filter" aria-label="{{ __('Category') }}">
            <a href="{{ url('shop') }}" @if (! $category) aria-current="page" @endif>{{ __('All') }}</a>
            @foreach ($categories as $one)
                <a href="{{ url('shop') }}?category={{ urlencode($one) }}" @if ($category === $one) aria-current="page" @endif>{{ \App\Support\Own::t($one) }}</a>
            @endforeach
        </nav>
    @endif
    @if ($products->count())
        <ul class="shop">
            @foreach ($products as $product)
                <li>
                    <a href="{{ url('shop/'.$product->slug) }}">
                        @if ($product->image)<img src="{{ $product->image->thumb_url ?? $product->image->url }}" alt="" loading="lazy">@endif
                        <span class="shop-name">{{ $product->shown('title') }}</span>
                    </a>
                    <p class="price">{{ $product->priceLabel() }}@if ($product->soldOut()) · {{ __('Sold out') }}@endif</p>
                    @if ($product->shown('excerpt'))<p>{{ $product->shown('excerpt') }}</p>@endif
                </li>
            @endforeach
        </ul>
        {{ $products->links('pagination') }}
    @else
        <p>{{ __('Nothing is for sale yet.') }}</p>
    @endif
@endif
