<x-templated :edit="'/admin/videos/'.$video->id.'/edit'" type="library" :title="$video->shown('title')">
    <div class="lesson">
        <p><a href="{{ url('/library') }}">{{ __('Video library') }}</a>@if ($video->topic) · <a href="{{ url('/library?topic='.urlencode($video->topic)) }}">{{ \App\Support\Own::t($video->topic) }}</a>@endif @if ($video->speaker) · <a href="{{ url('/library?speaker='.urlencode($video->speaker)) }}">{{ $video->speaker }}</a>@endif</p>
        @if ($embed)<iframe src="{{ auth()->check() ? $embed.(str_contains($embed, '?') ? '&' : '?').(str_contains($embed, 'youtube') ? 'enablejsapi=1&origin='.urlencode(request()->getSchemeAndHttpHost()) : 'api=1') : $embed }}" data-watch title="{{ $video->shown('title') }}" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif
        @if ($video->video)<video controls preload="metadata" data-watch src="{{ url('/library/'.$video->slug.'/file') }}" aria-label="{{ $video->shown('title') }}"></video>@endif
        @auth
            <form method="post" action="{{ url('/library/'.$video->slug.'/mark') }}" class="form video-mark">
                @csrf
                <input type="hidden" name="watched" value="{{ $mine?->watched ? 0 : 1 }}">
                <p id="video-watched" role="status" @if (! $mine?->watched) hidden @endif>✓ {{ __('Watched') }}</p>
                <button type="submit" @class(['quiet' => $mine?->watched])>{{ $mine?->watched ? __('Mark as not watched') : __('Mark as watched') }}</button>
            </form>
        @endauth
        {!! \App\Support\Html::clean($video->shown('body')) !!}
    </div>
    @auth
        @include('courses.watch', ['hold' => false, 'at' => ['file' => (int) $mine?->seconds, 'link' => (int) $mine?->seconds], 'save' => url('/library/'.$video->slug.'/watched')])
    @endauth
</x-templated>
