@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @forelse ($posts as $post)
        <div class="card">
            @if ($post->image)<img src="{{ $post->image->url }}" alt="" loading="lazy">@endif
            <h3><a href="{{ url('blog/'.$post->slug) }}">{{ $post->shown('title') }}</a></h3>
            @if ($post->published_at)<p class="date">{{ $post->published_at->translatedFormat('j F Y') }}</p>@endif
            @if ($post->shown('excerpt'))<p>{{ $post->shown('excerpt') }}</p>@endif
        </div>
    @empty
        <p>{{ __('Nothing has been posted yet.') }}</p>
    @endforelse
</div>
