@if ($words !== '' && $results)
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
