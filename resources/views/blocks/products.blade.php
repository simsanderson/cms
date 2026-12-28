@if ($editing || $products->isNotEmpty())
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($products->isNotEmpty())
        <ul class="shop">
            @foreach ($products as $product)
                @include('shop.card')
            @endforeach
        </ul>
    @else
        <p>{{ __('Nothing to show here yet.') }}</p>
    @endif
@endif
