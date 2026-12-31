<x-site :edit="'/admin/products/'.$product->id.'/edit'" :title="$product->shown('title')" :draft="! $product->published" :blocks="true" :image="$product->image && $product->image->disk !== 'local' ? $product->image->url : null" :description="$product->shown('excerpt')">
    {!! \App\Blocks\Templates::render('product', ['record' => $product]) !!}
</x-site>
