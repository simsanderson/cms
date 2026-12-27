@if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
@foreach ($p['items'] as $i => $one)
    <details class="question" @if ($editing) open @endif><summary><span{{ $at("items.$i.question") }}>{{ $one['question'] }}</span></summary><p class="lines"{{ $at("items.$i.answer") }}>{{ $one['answer'] }}</p></details>
@endforeach
