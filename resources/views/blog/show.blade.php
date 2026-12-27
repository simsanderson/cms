<x-site :title="$post->shown('title')" :draft="! $post->published">
    <h1>{{ $post->shown('title') }}</h1>
    @if ($post->published_at)<p class="date">{{ $post->published_at->translatedFormat('j F Y') }}</p>@endif
    @if ($post->image)<p><img src="{{ $post->image->url }}" alt="{{ \App\Support\Own::t($post->image->alt) }}"></p>@endif
    {!! \App\Models\Form::place(\App\Support\Html::clean($post->shown('body'))) !!}
</x-site>
