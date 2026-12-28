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
                @include('shop.card')
            @endforeach
        </ul>
        {{ $products->links('pagination') }}
    @else
        <p>{{ __('Nothing is for sale yet.') }}</p>
    @endif
@endif
