@if ($lead)
    <article class="card news-lead">
        @if ($lead->image && $lead->image->disk !== 'local')<img src="{{ $lead->image->url }}" alt="">@endif
        <h2><a href="{{ url('blog/'.$lead->slug) }}">{{ $lead->shown('title') }}</a></h2>
        <p class="date">{{ $lead->published_at?->translatedFormat('j F Y') }}@if ($lead->byline) · {{ __('By :name', ['name' => $lead->byline->name]) }}@endif</p>
        @if ($lead->shown('excerpt'))<p>{{ $lead->shown('excerpt') }}</p>@endif
    </article>
    <div class="cards">
        @forelse ($sections as $one)
            <div class="card">
                <h3><a href="{{ url('blog/section/'.$one->section->slug) }}">{{ \App\Support\Own::t($one->section->name) }}</a></h3>
                <ul>
                    @foreach ($one->posts as $post)<li><a href="{{ url('blog/'.$post->slug) }}">{{ $post->shown('title') }}</a></li>@endforeach
                </ul>
            </div>
        @empty
            @foreach ($rest as $post)
                <div class="card">
                    <h3><a href="{{ url('blog/'.$post->slug) }}">{{ $post->shown('title') }}</a></h3>
                    @if ($post->shown('excerpt'))<p>{{ $post->shown('excerpt') }}</p>@endif
                </div>
            @endforeach
        @endforelse
    </div>
@else
    <p>{{ __('Nothing has been posted yet.') }}</p>
@endif
