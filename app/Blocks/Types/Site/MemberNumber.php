<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class MemberNumber extends SiteBlock
{
    public function key(): string
    {
        return 'member-number';
    }

    public function label(): string
    {
        return __('My account and member number');
    }

    public function where(): array
    {
        return ['header'];
    }

    public function bare(array $props): bool
    {
        return true;
    }
}
