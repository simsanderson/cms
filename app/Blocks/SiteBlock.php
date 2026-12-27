<?php

namespace App\Blocks;

/** A block that stands for something of the page being shown, and so is offered only in templates. */
abstract class SiteBlock extends Block
{
    public function group(): string
    {
        return __('This template');
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }
}
