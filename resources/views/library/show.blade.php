<x-templated :edit="'/admin/videos/'.$video->id.'/edit'" type="library" :title="$video->shown('title')">
    <div class="lesson">
        <p><a href="{{ url('/library') }}">{{ __('Video library') }}</a>@if ($video->topic) · <a href="{{ url('/library?topic='.urlencode($video->topic)) }}">{{ \App\Support\Own::t($video->topic) }}</a>@endif @if ($video->speaker) · <a href="{{ url('/library?speaker='.urlencode($video->speaker)) }}">{{ $video->speaker }}</a>@endif</p>
        @if ($access->open)
            @if ($embed)<iframe src="{{ $embed }}" title="{{ $video->shown('title') }}" referrerpolicy="strict-origin-when-cross-origin" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif
            @if ($video->video)<video controls preload="metadata" src="{{ url('/library/'.$video->slug.'/file') }}" aria-label="{{ $video->shown('title') }}"></video>@endif
        @else
            <p class="note">{{ __('This video is for those who have the library.') }}</p>
            @include('library.subscribe')
        @endif
        {!! \App\Support\Html::clean($video->shown('body')) !!}
    </div>
</x-templated>
