@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
<dl class="numbers">
    @foreach ($p['items'] as $one)
        <div><dt>{{ $one['number'] }}</dt><dd>{{ $one['label'] }}</dd></div>
    @endforeach
</dl>
