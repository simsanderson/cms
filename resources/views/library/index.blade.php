<x-templated type="library" :title="__('Video library')">
    @if (session('subscribed'))<p class="sent" role="status">{{ $access->open ? __('You are subscribed.') : __('PayPal has not sent the first payment yet. The library opens as soon as it does.') }}</p>@endif
    @include('library.subscribe')
    <form method="get" action="{{ url('/library') }}" class="library-find form" role="search">
        <label>{{ __('Search') }} <input type="search" name="search" value="{{ $search }}"></label>
        @if ($topics->isNotEmpty())
            <label>{{ __('Topic') }} <select name="topic"><option value="">{{ __('All topics') }}</option>@foreach ($topics as $one)<option value="{{ $one }}" @selected($one === $topic)>{{ \App\Support\Own::t($one) }}</option>@endforeach</select></label>
        @endif
        @if ($speakers->isNotEmpty())
            <label>{{ __('Speaker') }} <select name="speaker"><option value="">{{ __('All speakers') }}</option>@foreach ($speakers as $one)<option value="{{ $one }}" @selected($one === $speaker)>{{ $one }}</option>@endforeach</select></label>
        @endif
        <button type="submit">{{ __('Find') }}</button>
    </form>
    @if ($videos->isEmpty())
        <p>{{ __('No videos were found.') }}</p>
    @endif
    @foreach ($videos->getCollection()->groupBy(fn ($video) => (string) $video->topic) as $name => $group)
        <h2>{{ $name === '' ? __('Other videos') : \App\Support\Own::t($name) }}</h2>
        <ul class="videos">
            @foreach ($group as $video)
                <li>
                    <a href="{{ url('/library/'.$video->slug) }}">
                        <span class="video-still">@if ($video->image)<img src="{{ $video->image->url }}" alt="" loading="lazy">@elseif (\App\Services\Stills::has($video))<img src="{{ url('/library/'.$video->slug.'/still') }}" alt="" loading="lazy">@endif<span aria-hidden="true">▶</span></span>
                        <strong>{{ $video->shown('title') }}</strong>
                        @if ($video->speaker)<span class="note">{{ $video->speaker }}</span>@endif
                        <span class="video-watch">{{ __('Watch') }}</span>
                    </a>
                </li>
            @endforeach
        </ul>
    @endforeach
    {{ $videos->links() }}
</x-templated>
