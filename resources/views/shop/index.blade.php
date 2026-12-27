<x-site :title="__('Shop')" :blocks="true">
    {!! \App\Blocks\Templates::render('shop', ['products' => $products, 'categories' => $categories, 'category' => $category]) !!}
</x-site>
