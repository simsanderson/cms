<div class="month-turn">
    <a class="arrow" href="{{ url('/events?view=month&month='.$month->subMonth()->format('Y-m')) }}" aria-label="{{ __('The month before') }}">&#8249;</a>
    <h2>{{ $month->translatedFormat('F Y') }}</h2>
    <a class="arrow" href="{{ url('/events?view=month&month='.$month->addMonth()->format('Y-m')) }}" aria-label="{{ __('The month after') }}">&#8250;</a>
</div>
@php($start = $month->startOfWeek(\Carbon\CarbonInterface::SUNDAY))
<table class="month">
    <thead>
        <tr>@for ($i = 0; $i < 7; $i++)<th scope="col">{{ $start->addDays($i)->translatedFormat('D') }}</th>@endfor</tr>
    </thead>
    <tbody>
        @for ($day = $start; $day <= $month->endOfMonth(); )
            <tr>
                @for ($i = 0; $i < 7; $i++, $day = $day->addDay())
                    @php($on = $days->get($day->toDateString(), collect()))
                    <td class="{{ $day->month !== $month->month ? 'other' : ($on->isEmpty() ? 'empty' : '') }}{{ $day->isToday() ? ' now' : '' }}">
                        <span class="day">{{ $day->day }}<span class="long"> {{ $day->translatedFormat('l') }}</span></span>
                        @if ($day->month === $month->month)
                            @foreach ($on as $row)
                                <a href="{{ url('/events/'.$row->event->slug.($row->event->repeats ? '?date='.$row->one->date : '')) }}">@unless ($row->event->all_day)<small>{{ $row->one->start->translatedFormat('g:i a') }}</small> @endunless{{ $row->event->shown('title') }}</a>
                            @endforeach
                        @endif
                    </td>
                @endfor
            </tr>
        @endfor
    </tbody>
</table>
@if ($days->isEmpty())<p>{{ __('Nothing is on this month.') }}</p>@endif
<style>
    .month-turn { display: flex; align-items: center; justify-content: space-between; gap: var(--space-3); }
    .month-turn .arrow { font-size: 2rem; text-decoration: none; padding: 0 var(--space-3); }
    .month { display: table; width: 100%; table-layout: fixed; border-collapse: collapse; }
    .month th, .month td { border: 1px solid var(--color-line); padding: var(--space-2); vertical-align: top; text-align: start; overflow-wrap: anywhere; }
    .month td { height: 6rem; }
    .month td.other { opacity: .35; }
    .month td.now .day { font-weight: 700; color: var(--color-accent); }
    .month td a { display: block; font-size: var(--text-tiny); margin-top: var(--space-2); }
    .month .long { display: none; }
    /* On a phone, a list of the days that have something. */
    @media (max-width: 40rem) {
        .month, .month tbody, .month tr, .month td { display: block; width: auto; height: auto; }
        .month thead, .month td.empty, .month td.other { display: none; }
        .month td { margin-bottom: var(--space-2); }
        .month .long { display: inline; }
        .month td a { font-size: inherit; }
    }
</style>
