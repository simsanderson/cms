<x-site :title="$post->shown('title')" :draft="! $post->published" :blocks="true">
    {!! \App\Blocks\Templates::render('post', ['record' => $post]) !!}
</x-site>
