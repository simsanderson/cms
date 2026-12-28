{{-- A page whose own part is fixed (a cart, a sign-up), laid out by the template for its kind. --}}
@props(['type', 'title'])
<x-site :title="$title" :blocks="true">
    {!! \App\Blocks\Templates::render($type, ['part' => ['title' => $title, 'html' => (string) $slot]]) !!}
</x-site>
