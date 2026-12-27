<x-site :title="__('Blog')">
    <h1>{{ __('Blog') }}</h1>
    @forelse ($posts as $post)
        <article>
            <h2><a href="{{ url('blog/' . $post->slug) }}">{{ $post->shown('title') }}</a></h2>
            <p class="date">{{ $post->published_at->translatedFormat('j F Y') }}</p>
            @if ($post->shown('excerpt'))<p>{{ $post->shown('excerpt') }}</p>@endif
        </article>
    @empty
        <p>{{ __('Nothing has been posted yet.') }}</p>
    @endforelse
    {{ $posts->links('pagination') }}
</x-site>
