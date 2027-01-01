@php($related = $product->exists && $product->category ? \App\Models\Product::where('published', true)->seenBy(auth()->user())->whereKeyNot($product->id)->in($product->category)->with('image')->latest('id')->limit(4)->get() : collect())
@if ($related->isNotEmpty())
    <section class="card-box">
        <h2>{{ __('You may also like') }}</h2>
        <ul class="cart">
            @foreach ($related as $one)
                <li><span class="cart-what"><a href="{{ url('/shop/'.$one->slug) }}">{{ $one->shown('title') }}</a></span> <span>{{ \App\Support\Money::show((int) $one->price) }}</span></li>
            @endforeach
        </ul>
    </section>
@endif
