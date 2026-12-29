{!! '<?xml version="1.0" encoding="UTF-8"?>' !!}
<rss version="2.0" xmlns:dc="http://purl.org/dc/elements/1.1/">
    <channel>
        <title>{{ config('app.name') }}{{ $section ? ' - '.$section->name : '' }}</title>
        <link>{{ url($section ? 'blog/section/'.$section->slug : 'blog') }}</link>
        <description>{{ config('app.name') }}</description>
        @foreach ($posts as $post)
            <item>
                <title>{{ $post->title }}</title>
                <link>{{ url('blog/'.$post->slug) }}</link>
                <guid>{{ url('blog/'.$post->slug) }}</guid>
                @if ($post->published_at)<pubDate>{{ $post->published_at->toRssString() }}</pubDate>@endif
                @if ($post->byline)<dc:creator>{{ $post->byline->name }}</dc:creator>@endif
                @if ($post->section)<category>{{ $post->section->name }}</category>@endif
                @if ($post->excerpt)<description>{{ $post->excerpt }}</description>@endif
            </item>
        @endforeach
    </channel>
</rss>
