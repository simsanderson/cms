<x-site :title="__('Search')" :draft="false">
    <h1>{{ __('Search') }}</h1>
    <form class="search" role="search" action="{{ url('/search') }}">
        <input type="search" name="q" value="{{ $words }}" maxlength="100" required aria-label="{{ __('Search this site') }}" placeholder="{{ __('Search this site') }}" @if ($words === '') autofocus @endif>
        <button>{{ __('Search') }}</button>
    </form>
    @if ($words !== '')
        @forelse ($results as $result)
            <article>
                <h2><a href="{{ $result['url'] }}">{{ $result['title'] }}</a></h2>
                @if ($result['date'])<p class="date">{{ $result['date']->translatedFormat('j F Y') }}</p>@endif
                @if ($result['excerpt'] !== '')<p>{{ $result['excerpt'] }}</p>@endif
            </article>
        @empty
            <p>{{ __('Nothing was found for “:words”.', ['words' => $words]) }}</p>
        @endforelse
        {{ $results->links('pagination') }}
    @endif
</x-site>
