<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

/** A group of files to take away, folded up under its name. */
class Downloads extends Block
{
    public function key(): string
    {
        return 'downloads';
    }

    public function label(): string
    {
        return __('Downloads');
    }

    public function group(): string
    {
        return __('Sections');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('open', __('At first'), ['no' => __('Folded up'), 'yes' => __('Open')]),
            $this->items(__('Files'), [
                $this->field('name', 'text', __('Name')),
                $this->field('file', 'file', __('File')),
            ]),
        ];
    }
}
