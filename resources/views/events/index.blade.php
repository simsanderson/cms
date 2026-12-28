<x-templated type="event" :title="__('Events')">
    @if ($rows->isEmpty())
        <p>{{ __('Nothing is coming up just now.') }}</p>
    @endif
    @foreach ($rows->groupBy(fn ($row) => $row->one->start->translatedFormat('F Y')) as $month => $group)
        <h2>{{ $month }}</h2>
        <ul class="events">
            @foreach ($group as $row)
                <li>
                    <span class="event-day" aria-hidden="true"><strong>{{ $row->one->start->format('j') }}</strong>{{ $row->one->start->translatedFormat('M') }}</span>
                    <span>
                        <a href="{{ url('/events/'.$row->event->slug.($row->event->repeats ? '?date='.$row->one->date : '')) }}">{{ $row->event->shown('title') }}</a>
                        <span class="date">{{ $row->event->when($row->one) }}@if ($row->event->place) · {{ $row->event->place }}@endif</span>
                        @if ($row->event->shown('excerpt'))<span>{{ $row->event->shown('excerpt') }}</span>@endif
                    </span>
                </li>
            @endforeach
        </ul>
    @endforeach
</x-templated>
