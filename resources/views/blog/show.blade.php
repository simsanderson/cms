<x-site :title="$post->title" :draft="! $post->published">
    <h1>{{ $post->title }}</h1>
    @if ($post->published_at)<p class="date">{{ $post->published_at->translatedFormat('j F Y') }}</p>@endif
    {!! str($post->body ?? '')->sanitizeHtml() !!}
</x-site>
