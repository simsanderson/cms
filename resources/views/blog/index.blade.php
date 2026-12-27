<x-site :title="__('Blog')" :blocks="true">
    {!! \App\Blocks\Templates::render('blog', ['posts' => $posts]) !!}
</x-site>
