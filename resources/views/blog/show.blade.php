<x-site :title="$post->shown('title')" :draft="! $post->published" :blocks="$post->blocks !== null">
    <h1>{{ $post->shown('title') }}</h1>
    @if ($post->published_at)<p class="date lead">{{ $post->published_at->translatedFormat('j F Y') }}</p>@endif
    @if ($post->image)<p class="lead"><img src="{{ $post->image->url }}" alt="{{ \App\Support\Own::t($post->image->alt) }}"></p>@endif
    @if ($post->blocks !== null){!! $post->shownBlocks() !!}@else{!! \App\Models\Form::place(\App\Support\Html::clean($post->shown('body'))) !!}@endif
</x-site>
