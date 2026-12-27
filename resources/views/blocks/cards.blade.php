@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $one)
        <div class="card">
            @if (filled($one['image']))<img src="{{ $one['image'] }}" alt="" loading="lazy">@endif
            <h3>{{ $one['title'] }}</h3>
            @if (filled($one['text']))<p class="lines">{{ $one['text'] }}</p>@endif
            @if (filled($one['button']) && filled($one['url']))<p class="buttons"><a class="button" href="{{ $one['url'] }}">{{ $one['button'] }}</a></p>@endif
        </div>
    @endforeach
</div>
