{{-- A page whose own part is fixed (a cart, a sign-up), laid out by the template for its kind. --}}
@props(['type', 'title', 'edit' => null, 'schema' => null])
<x-site :schema="$schema" :title="$title" :blocks="true" :edit="$edit">
    {!! \App\Blocks\Templates::render($type, ['part' => ['title' => $title, 'html' => (string) $slot]]) !!}
</x-site>
