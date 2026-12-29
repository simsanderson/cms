<x-site :edit="'/admin/posts/'.$post->id.'/edit'" :title="$post->shown('title')" :draft="! $post->published" :blocks="true" :design="$post->design">
    {!! \App\Blocks\Templates::render('post', ['record' => $post]) !!}
</x-site>
