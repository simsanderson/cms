<x-site :title="__('Book a time')">
    <h1>{{ __('Book a time') }}</h1>
    @if ($types->isEmpty())<p>{{ __('Nothing can be booked just now.') }}</p>@endif
    <ul class="events">
        @foreach ($types as $type)
            <li>
                <div>
                    <h2 class="event-title"><a href="{{ url('/book/'.$type->slug) }}">{{ \App\Support\Own::t($type->name) }}</a></h2>
                    <p class="event-when">{{ __(':count minutes', ['count' => $type->minutes]) }}@if ($type->place) · {{ $type->place }}@endif</p>
                    @if ($type->description)<p>{{ \App\Support\Own::t($type->description) }}</p>@endif
                    <p class="blk"><a class="button" href="{{ url('/book/'.$type->slug) }}">{{ __('Choose a time') }}</a></p>
                </div>
            </li>
        @endforeach
    </ul>
</x-site>
