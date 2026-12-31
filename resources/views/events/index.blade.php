<x-templated type="event" :title="__('Events')">
    @if ($rows->isEmpty())
        <p>{{ __('Nothing is coming up just now.') }}</p>
    @endif
    @foreach ($rows->groupBy(fn ($row) => $row->one->start->translatedFormat('F Y')) as $month => $group)
        <h2 class="event-month">{{ $month }}</h2>
        <ul class="events">
            @foreach ($group as $row)
                @php($at = url('/events/'.$row->event->slug.($row->event->repeats ? '?date='.$row->one->date : '')))
                <li>
                    <p class="event-when">{{ $row->event->when($row->one) }}</p>
                    <h3 class="event-title"><a href="{{ $at }}">{{ $row->event->shown('title') }}</a></h3>
                    @if ($row->event->place || $row->event->address)<p class="event-where">{{ implode(' · ', array_filter([$row->event->place, $row->event->address])) }}</p>@endif
                    @if ($row->event->shown('excerpt'))<p>{{ $row->event->shown('excerpt') }}</p>@endif
                    {{-- The title already says where it leads, so the picture is not read out as a second link. --}}
                    @if ($row->event->image)<a class="event-picture" href="{{ $at }}" tabindex="-1" aria-hidden="true"><img src="{{ $row->event->image->url }}" alt="" loading="lazy"></a>@endif
                </li>
            @endforeach
        </ul>
    @endforeach
</x-templated>
