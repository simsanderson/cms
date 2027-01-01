<x-templated type="event" :title="$heading">
    <div class="events-page">
    <form class="events-bar" method="get" action="{{ url('/events') }}" role="search">
        <input type="search" name="q" value="{{ $find }}" maxlength="100" placeholder="{{ __('Search for events') }}" aria-label="{{ __('Search for events') }}">
        @if ($past)<input type="hidden" name="past" value="1">@endif
        <button type="submit">{{ __('Find events') }}</button>
        <a href="{{ url('/events') }}" @empty($month) aria-current="page" @endempty>{{ __('List') }}</a>
        <a href="{{ url('/events?view=month') }}" @isset($month) aria-current="page" @endisset>{{ __('Month') }}</a>
    </form>
    @isset($month)
        @include('events.month')
    @else
    <div class="events-turn">
        <a class="arrow" href="{{ url('/events?past=1') }}" aria-label="{{ __('Past events') }}">&#8249;</a>
        <a class="arrow" @if ($past || $from) href="{{ url('/events') }}" @else aria-disabled="true" @endif aria-label="{{ __('Coming events') }}">&#8250;</a>
        <a class="today" href="{{ url('/events') }}">{{ __('Today') }}</a>
        <details>
            <summary>{{ $past ? __('Past events') : ($from ? __('From :date', ['date' => $from->translatedFormat('j F Y')]) : __('Upcoming')) }}</summary>
            <form method="get" action="{{ url('/events') }}">
                <label>{{ __('Show events from') }} <input type="date" name="from" value="{{ $from?->toDateString() }}" required></label>
                <button type="submit">{{ __('Show') }}</button>
            </form>
        </details>
    </div>
    @if ($rows->isEmpty())
        <p>{{ $find !== '' ? __('No events match that.') : ($past ? __('There are no past events.') : __('Nothing is coming up just now.')) }}</p>
    @endif
    @foreach ($rows->groupBy(fn ($row) => $row->one->start->translatedFormat('F Y')) as $month => $group)
        <h2 class="event-month">{{ $month }}</h2>
        <ul class="events">
            @foreach ($group as $row)
                @php($at = url('/events/'.$row->event->slug.($row->event->repeats ? '?date='.$row->one->date : '')))
                <li>
                    <div>
                    <p class="event-when">{{ $row->event->span($row->one) }}</p>
                    <h3 class="event-title"><a href="{{ $at }}">{{ $row->event->shown('title') }}</a></h3>
                    @if ($row->event->place || $row->event->address)<p class="event-where">{{ implode(' · ', array_filter([$row->event->place, $row->event->address])) }}</p>@endif
                    @if ($row->event->shown('excerpt'))<p>{{ $row->event->shown('excerpt') }}</p>@endif
                    </div>
                    {{-- The title already says where it leads, so the picture is not read out as a second link. --}}
                    @if ($row->event->image)<a class="event-picture" href="{{ $at }}" tabindex="-1" aria-hidden="true"><img src="{{ $row->event->image->url }}" alt="" loading="lazy"></a>@endif
                </li>
            @endforeach
        </ul>
    @endforeach
    @endisset
    </div>
</x-templated>
