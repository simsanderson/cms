@if (filled($p['title']))<h2>{{ $p['title'] }}</h2>@endif
@foreach ($p['items'] as $one)
    <details class="question"><summary>{{ $one['question'] }}</summary><p class="lines">{{ $one['answer'] }}</p></details>
@endforeach
