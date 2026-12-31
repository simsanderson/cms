<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

/** A PDF read on the page itself, with a link to keep it. */
class Document extends Block
{
    public function key(): string
    {
        return 'document';
    }

    public function label(): string
    {
        return __('PDF document');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('url', 'url', __('Address of the PDF')),
            $this->field('title', 'text', __('Title')),
        ];
    }
}
