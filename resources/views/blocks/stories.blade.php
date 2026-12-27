@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $one)
        <blockquote class="card"><p class="lines">{{ $one['quote'] }}</p>@if (filled($one['name']))<footer>{{ $one['name'] }}</footer>@endif</blockquote>
    @endforeach
</div>
