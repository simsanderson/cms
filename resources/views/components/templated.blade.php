{{-- A page whose own part is fixed (a cart, a sign-up), laid out by the template for its kind. --}}
@props(['type', 'title', 'edit' => null])
<x-site :title="$title" :blocks="true" :edit="$edit">
    {!! \App\Blocks\Templates::render($type, ['part' => ['title' => $title, 'html' => (string) $slot]]) !!}
</x-site>
