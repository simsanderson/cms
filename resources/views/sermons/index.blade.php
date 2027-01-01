<x-templated type="sermon" :title="\App\Support\SermonSection::name()">
    <form method="get" action="{{ \App\Support\SermonSection::url() }}" class="library-find form" role="search">
        <label>{{ __('Search') }} <input type="search" name="search" value="{{ $chosen['search'] }}"></label>
        @foreach (['speaker', 'series', 'service'] as $name)
            @if ($named[$name]->isNotEmpty())
                <label>{{ \App\Support\SermonSection::label($name) }} <select name="{{ $name }}"><option value="">{{ __('All') }}</option>@foreach ($named[$name] as $one)<option value="{{ $one }}" @selected($one === $chosen[$name])>{{ $name === 'speaker' ? $one : \App\Support\Own::t($one) }}</option>@endforeach</select></label>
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
    <p class="note"><a href="{{ \App\Support\SermonSection::url('/feed'.($chosen['series'] !== '' ? '?series='.urlencode($chosen['series']) : '')) }}">{{ __('Follow in a podcast app') }}</a></p>
    @if (array_filter($chosen))<p><a href="{{ \App\Support\SermonSection::url() }}">{{ __('Show all') }}</a></p>@endif
    @if ($sermons->isEmpty())
        <p>{{ __('Nothing was found.') }}</p>
    @endif
    <ul class="sermons">
        @foreach ($sermons as $sermon)
            <li>
                <a href="{{ \App\Support\SermonSection::url('/'.$sermon->slug) }}">{{ $sermon->shown('title') }}</a>
                @include('sermons.about')
                @if ($sermon->shown('excerpt'))<span>{{ $sermon->shown('excerpt') }}</span>@endif
            </li>
        @endforeach
    </ul>
    {{ $sermons->links() }}
</x-templated>
