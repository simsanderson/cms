<div class="course-search">
    @if ($show($p['title']))<h2{{ $at('title') }}>{{ $p['title'] }}</h2>@endif
    @if ($show($p['text']))<p class="lines"{{ $at('text') }}>{{ $p['text'] }}</p>@endif
    @include('courses.search', ['words' => '', 'category' => null])
</div>
