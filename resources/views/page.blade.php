<x-site :title="$page->is_home ? null : $page->shown('title')" :draft="! $page->published" :blocks="true">
    {!! \App\Blocks\Templates::render($page->is_home ? 'home' : 'page', ['record' => $page]) !!}
</x-site>
