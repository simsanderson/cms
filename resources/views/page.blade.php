<x-site :title="$page->is_home ? null : $page->shown('title')" :draft="! $page->published" :blocks="$page->blocks !== null">
    {{-- A banner at the top already says what the page is, so the title is only read out. --}}
    <h1 @class(['sr' => ($page->blocks[0]['type'] ?? null) === 'hero'])>{{ $page->shown('title') }}</h1>
    @if ($page->image)<p class="lead"><img src="{{ $page->image->url }}" alt="{{ \App\Support\Own::t($page->image->alt) }}"></p>@endif
    @if ($page->blocks !== null){!! $page->shownBlocks() !!}@else{!! \App\Models\Form::place(\App\Support\Html::clean($page->shown('body'))) !!}@endif
</x-site>
