<x-site :title="__('Search')" :blocks="true">
    {!! \App\Blocks\Templates::render('search', ['words' => $words, 'results' => $results]) !!}
</x-site>
