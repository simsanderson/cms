<x-site :record="$page" :edit="'/admin/pages/'.$page->id.'/builder'" :title="$page->is_home ? null : $page->shown('title')" :draft="! $page->published" :blocks="true" :design="$page->design" :image="$page->image && $page->image->disk !== 'local' ? $page->image->url : null">
    {!! \App\Blocks\Templates::render($page->is_home ? 'home' : 'page', ['record' => $page]) !!}
</x-site>
