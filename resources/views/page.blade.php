<x-site :title="$page->is_home ? null : $page->title" :draft="! $page->published">
    <h1>{{ $page->title }}</h1>
    {!! str($page->body ?? '')->sanitizeHtml() !!}
</x-site>
