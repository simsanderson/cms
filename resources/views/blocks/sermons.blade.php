@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @forelse ($sermons as $sermon)
        <div class="card">
            @if ($sermon->image)<img src="{{ $sermon->image->url }}" alt="" loading="lazy">@endif
            <h3><a href="{{ \App\Support\SermonSection::url('/'.$sermon->slug) }}">{{ $sermon->shown('title') }}</a></h3>
            @include('sermons.about')
            @if ($sermon->shown('excerpt'))<p>{{ $sermon->shown('excerpt') }}</p>@endif
        </div>
    @empty
        <p>{{ __('Nothing has been posted yet.') }}</p>
    @endforelse
</div>
