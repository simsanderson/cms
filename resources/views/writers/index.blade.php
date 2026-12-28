<x-templated type="writer" :title="__('Blogs')">
    @if ($blogs->isEmpty())
        <p>{{ __('Nothing has been posted yet.') }}</p>
    @endif
    <div class="cards">
        @foreach ($blogs as $blog)
            <div class="card">
                @if ($blog->image)<img src="{{ $blog->image->url }}" alt="" loading="lazy">@endif
                <h3><a href="{{ url('/blogs/'.$blog->slug) }}">{{ \App\Support\Own::t($blog->name) }}</a></h3>
                @if ($blog->latest)<p class="date">{{ \Carbon\Carbon::parse($blog->latest)->translatedFormat('j F Y') }}</p>@endif
                @if ($blog->about)<p>{{ \Illuminate\Support\Str::limit(\App\Support\Own::t($blog->about), 160) }}</p>@endif
            </div>
        @endforeach
    </div>
</x-templated>
