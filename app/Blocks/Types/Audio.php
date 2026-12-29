<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

class Audio extends Block
{
    public function key(): string
    {
        return 'audio';
    }

    public function label(): string
    {
        return __('Sound recording');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('url', 'url', __('Address of the recording')),
            $this->field('title', 'text', __('Title')),
            $this->field('detail', 'text', __('Who is heard')),
        ];
    }
}
