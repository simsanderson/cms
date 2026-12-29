@php
    $about = ($byline->image && $byline->image->disk !== 'local' ? '<p><img src="'.e($byline->image->url).'" alt="" width="160"></p>' : '')
        .($byline->about ? '<p>'.nl2br(e($byline->about)).'</p>' : '');
@endphp
<x-site :title="$byline->name" :blocks="true">
    {!! \App\Blocks\Templates::render('byline', ['posts' => $posts, 'part' => ['title' => $byline->name, 'html' => $about]]) !!}
</x-site>
