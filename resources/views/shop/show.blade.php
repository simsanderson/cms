<x-site :edit="'/admin/products/'.$product->id.'/edit'" :title="$product->shown('title')" :draft="! $product->published" :blocks="true">
    {!! \App\Blocks\Templates::render('product', ['record' => $product]) !!}
</x-site>
