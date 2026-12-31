<x-site :title="__('Shop')" :blocks="true">
    {!! \App\Blocks\Templates::render('shop', compact('byCategory', 'tiles', 'products', 'categories', 'total', 'category', 'search', 'sort')) !!}
</x-site>
