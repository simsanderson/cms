@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @forelse ($rows as $row)
        <div class="card">
            @if ($row->event->image)<img src="{{ $row->event->image->url }}" alt="" loading="lazy">@endif
            <h3><a href="{{ url('events/'.$row->event->slug) }}">{{ $row->event->shown('title') }}</a></h3>
            <p class="date">{{ $row->event->when($row->one) }}</p>
            @if ($row->event->place)<p>{{ $row->event->place }}</p>@endif
        </div>
    @empty
        <p>{{ __('Nothing is coming up just now.') }}</p>
    @endforelse
</div>
