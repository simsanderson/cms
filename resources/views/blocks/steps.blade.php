@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<ol class="steps">
    @foreach ($p['items'] as $one)
        <li><strong>{{ $one['title'] }}</strong>@if (filled($one['text']))<p class="lines">{{ $one['text'] }}</p>@endif</li>
    @endforeach
</ol>
