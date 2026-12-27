@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $one)
        <div class="card person">
            @if (filled($one['image']))<img src="{{ $one['image'] }}" alt="{{ $one['name'] }}" loading="lazy">@endif
            <h3>{{ $one['name'] }}</h3>
            @if (filled($one['role']))<p class="role">{{ $one['role'] }}</p>@endif
            @if (filled($one['text']))<p class="lines">{{ $one['text'] }}</p>@endif
        </div>
    @endforeach
</div>
