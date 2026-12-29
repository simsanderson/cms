<x-site :title="\App\Support\Own::t($section->name)" :blocks="true">
    {!! \App\Blocks\Templates::render('section', ['posts' => $posts, 'part' => ['title' => \App\Support\Own::t($section->name), 'html' => '']]) !!}
</x-site>
