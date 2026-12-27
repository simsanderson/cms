<x-site :title="\App\Support\Own::t($form->name)" :blocks="true">
    {!! \App\Blocks\Templates::render('form', ['form' => $form]) !!}
</x-site>
