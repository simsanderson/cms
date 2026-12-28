<x-templated type="writer" :title="\App\Support\Own::t($blog->name)">
    <p><a href="{{ url('/blogs') }}">← {{ __('Blogs') }}</a></p>
    @if ($blog->image)<p><img class="writer" src="{{ $blog->image->url }}" alt="{{ $blog->image->alt }}"></p>@endif
    @if ($blog->about)<p>{!! nl2br(e(\App\Support\Own::t($blog->about))) !!}</p>@endif
    @if ($entries->isEmpty())
        <p>{{ __('Nothing has been posted yet.') }}</p>
    @endif
    <ul class="sermons">
        @foreach ($entries as $entry)
            <li>
                <a href="{{ url('/blogs/'.$blog->slug.'/'.$entry->slug) }}">{{ $entry->shown('title') }}</a>
                <span class="date">{{ $entry->written_on->translatedFormat('j F Y') }}@unless ($entry->published) · {{ __('Draft') }}@endunless</span>
                @if ($entry->shown('excerpt'))<span>{{ $entry->shown('excerpt') }}</span>@endif
            </li>
        @endforeach
    </ul>
    {{ $entries->links() }}
    @include('writers.follow')
</x-templated>
