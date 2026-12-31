<x-site :edit="'/admin/posts/'.$post->id.'/edit'" :title="$post->shown('title')" :draft="! $post->published" :blocks="true" :design="$post->design" :image="$post->image && $post->image->disk !== 'local' ? $post->image->url : null" :description="$post->shown('excerpt')">
    {!! \App\Blocks\Templates::render('post', ['record' => $post]) !!}
</x-site>
