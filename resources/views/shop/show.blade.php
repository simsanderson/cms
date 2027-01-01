@php($currency = \App\Support\Money::currency())
@php($schema = $product->published && ($product->audience ?? 'all') === 'all' ? ['@type' => 'Product', 'name' => $product->shown('title'), 'description' => $product->shown('excerpt') ?: null, 'sku' => $product->sku ?: null,
    'image' => $product->image && $product->image->disk !== 'local' ? url($product->image->url) : null,
    'offers' => ['@type' => 'Offer', 'price' => \App\Support\Money::typed($product->variants->map(fn ($one) => $one->price ?? $product->price)->min() ?? $product->price), 'priceCurrency' => $currency, 'availability' => 'https://schema.org/'.($product->soldOut() ? 'OutOfStock' : 'InStock'), 'url' => url('shop/'.$product->slug)]] : null)
@php($reviews = \App\Models\ProductReview::with('user')->where('product_id', $product->id)->where('approved', true)->latest('id')->get())
@php($schema = $schema && $reviews->isNotEmpty() ? $schema + ['aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => round($reviews->avg('stars'), 1), 'reviewCount' => $reviews->count()]] : $schema)
<x-site :schema="$schema" :edit="'/admin/products/'.$product->id.'/edit'" :title="$product->shown('title')" :draft="! $product->published" :blocks="true" :image="$product->image && $product->image->disk !== 'local' ? $product->image->url : null" :description="$product->shown('excerpt')">
    {!! \App\Blocks\Templates::render('product', ['record' => $product]) !!}
    <div class="blk after"><div class="in">
    @include('shop.reviews')
    @include('shop.related')
    </div></div>
</x-site>
