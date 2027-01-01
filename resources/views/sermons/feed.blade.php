{!! '<'.'?xml version="1.0" encoding="UTF-8"?'.'>' !!}
<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:atom="http://www.w3.org/2005/Atom">
    <channel>
        <title>{{ $title }}</title>
        <link>{{ \App\Support\SermonSection::url() }}</link>
        <atom:link href="{{ $self }}" rel="self" type="application/rss+xml"/>
        <description>{{ $about }}</description>
        <language>{{ \App\Services\Languages::site() }}</language>
        <itunes:author>{{ config('app.name') }}</itunes:author>
        <itunes:summary>{{ $about }}</itunes:summary>
        <itunes:explicit>false</itunes:explicit>
        @if ($image)<itunes:image href="{{ $image }}"/>@endif
        @foreach ($items as $item)
            <item>
                <title>{{ $item['sermon']->shown('title') }}</title>
                <link>{{ \App\Support\SermonSection::url('/'.$item['sermon']->slug) }}</link>
                <guid isPermaLink="false">sermon-{{ $item['sermon']->id }}</guid>
                @if ($item['sermon']->preached_on)<pubDate>{{ $item['sermon']->preached_on->toRfc2822String() }}</pubDate>@endif
                <description>{{ $item['sermon']->shown('excerpt') ?: $item['sermon']->shown('title') }}</description>
                @if ($item['sermon']->speaker)<itunes:author>{{ $item['sermon']->speaker }}</itunes:author>@endif
                <enclosure url="{{ $item['url'] }}" length="{{ $item['size'] }}" type="{{ $item['type'] }}"/>
            </item>
        @endforeach
    </channel>
</rss>
