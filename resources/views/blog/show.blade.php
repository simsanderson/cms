@php($schema = ['@type' => 'Article', 'headline' => $post->shown('title'), 'datePublished' => $post->published_at?->toIso8601String(), 'dateModified' => $post->updated_at?->toIso8601String(), 'image' => $post->image && $post->image->disk !== 'local' ? url($post->image->url) : null, 'author' => $post->byline ? ['@type' => 'Person', 'name' => $post->byline->name] : null])
<x-site :record="$post" :schema="$schema" :edit="'/admin/posts/'.$post->id.'/edit'" :title="$post->shown('title')" :draft="! $post->published" :blocks="true" :design="$post->design" :image="$post->image && $post->image->disk !== 'local' ? $post->image->url : null" :description="$post->shown('excerpt')">
    {!! \App\Blocks\Templates::render('post', ['record' => $post]) !!}
    <div class="blk after"><div class="in">
    @include('blog.after')
    </div></div>
</x-site>
