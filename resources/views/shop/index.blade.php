<x-site :title="__('Shop')" :blocks="true">
    {!! \App\Blocks\Templates::render('shop', compact('products', 'categories', 'total', 'category', 'search', 'sort')) !!}
</x-site>
