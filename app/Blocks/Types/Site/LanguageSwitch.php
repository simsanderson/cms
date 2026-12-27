<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class LanguageSwitch extends SiteBlock
{
    public function key(): string
    {
        return 'languages';
    }

    public function label(): string
    {
        return __('Language choice');
    }

    public function where(): array
    {
        return ['header', 'footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }
}
