<x-templated type="page" :title="__('Sermons')">
    <form method="get" action="{{ url('/sermons') }}" class="library-find form" role="search">
        <label>{{ __('Search') }} <input type="search" name="search" value="{{ $chosen['search'] }}"></label>
        @foreach (['speaker' => [__('Speaker'), __('All speakers')], 'series' => [__('Series'), __('All series')], 'service' => [__('Service'), __('All services')]] as $name => [$label, $all])
            @if ($named[$name]->isNotEmpty())
                <label>{{ $label }} <select name="{{ $name }}"><option value="">{{ $all }}</option>@foreach ($named[$name] as $one)<option value="{{ $one }}" @selected($one === $chosen[$name])>{{ $name === 'speaker' ? $one : \App\Support\Own::t($one) }}</option>@endforeach</select></label>
            @endif
        @endforeach
        @if ($books)
            <label>{{ __('Book') }} <select name="book"><option value="">{{ __('All books') }}</option>@foreach ($books as $number => $book)<option value="{{ $number }}" @selected((string) $number === $chosen['book'])>{{ $book }}</option>@endforeach</select></label>
        @endif
        @if ($years->count() > 1)
            <label>{{ __('Year') }} <select name="year"><option value="">{{ __('All years') }}</option>@foreach ($years as $year)<option value="{{ $year }}" @selected((string) $year === $chosen['year'])>{{ $year }}</option>@endforeach</select></label>
        @endif
        <button type="submit">{{ __('Find') }}</button>
    </form>
    @if (array_filter($chosen))<p><a href="{{ url('/sermons') }}">{{ __('Show all sermons') }}</a></p>@endif
    @if ($sermons->isEmpty())
        <p>{{ __('No sermons were found.') }}</p>
    @endif
    <ul class="sermons">
        @foreach ($sermons as $sermon)
            <li>
                <a href="{{ url('/sermons/'.$sermon->slug) }}">{{ $sermon->shown('title') }}</a>
                @include('sermons.about')
                @if ($sermon->shown('excerpt'))<span>{{ $sermon->shown('excerpt') }}</span>@endif
            </li>
        @endforeach
    </ul>
    {{ $sermons->links() }}
</x-templated>
