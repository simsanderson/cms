<x-site :title="$page->is_home ? null : $page->title" :draft="! $page->published">
    <h1>{{ $page->title }}</h1>
    @if ($page->image)<p><img src="{{ $page->image->url }}" alt="{{ $page->image->alt }}"></p>@endif
    {!! \App\Models\Form::place(\App\Support\Html::clean($page->body)) !!}
</x-site>
