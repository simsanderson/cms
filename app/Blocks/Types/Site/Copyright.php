<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class Copyright extends SiteBlock
{
    public function key(): string
    {
        return 'copyright';
    }

    public function label(): string
    {
        return __('Copyright line');
    }

    public function where(): array
    {
        return ['footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [
            $this->field('text', 'text', __('Name')),
        ];
    }
}
