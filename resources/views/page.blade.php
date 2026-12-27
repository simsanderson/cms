<x-site :title="$page->is_home ? null : $page->shown('title')" :draft="! $page->published">
    <h1>{{ $page->shown('title') }}</h1>
    @if ($page->image)<p><img src="{{ $page->image->url }}" alt="{{ \App\Support\Own::t($page->image->alt) }}"></p>@endif
    {!! \App\Models\Form::place(\App\Support\Html::clean($page->shown('body'))) !!}
</x-site>
