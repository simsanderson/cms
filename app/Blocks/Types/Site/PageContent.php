<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;
use App\Models\Form;
use App\Support\Html;

class PageContent extends SiteBlock
{
    public function key(): string
    {
        return 'page-content';
    }

    public function label(): string
    {
        return __('What the page says');
    }

    public function where(): array
    {
        return ['home', 'page', 'post', 'form', 'product'];
    }

    /** A page made of blocks brings its own widths and spacing. */
    public function bare(array $props): bool
    {
        return Context::get('record')?->blocks !== null;
    }

    public function data(array $props): array
    {
        $record = Context::get('record');
        $form = Context::get('form');

        // Drawn with nothing in the context, so a page cannot contain itself.
        return ['html' => Context::with([], fn () => match (true) {
            $record !== null && $record->blocks !== null => $record->shownBlocks(),
            $record !== null => Form::place(Html::clean($record->shown('body'))),
            $form !== null => view('forms.form', ['form' => $form])->render(),
            default => '',
        })];
    }
}
