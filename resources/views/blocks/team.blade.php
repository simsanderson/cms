@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
<div class="cards">
    @foreach ($p['items'] as $i => $one)
        <div class="card person">
            @if (filled($one['image']))<img{{ $picture("items.$i.image") }} src="{{ $one['image'] }}" alt="{{ $one['name'] }}" loading="lazy">@endif
            <h3{{ $at("items.$i.name") }}>{{ $one['name'] }}</h3>
            @if ($show($one['role']))<p class="role"{{ $at("items.$i.role") }}>{{ $one['role'] }}</p>@endif
            @if ($show($one['text']))<p class="lines"{{ $at("items.$i.text") }}>{{ $one['text'] }}</p>@endif
        </div>
    @endforeach
</div>
