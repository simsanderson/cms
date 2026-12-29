<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class SiteName extends SiteBlock
{
    public function key(): string
    {
        return 'site-name';
    }

    public function label(): string
    {
        return __('Site name or logo');
    }

    public function where(): array
    {
        return ['header', 'footer'];
    }

    public function bare(array $props): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [
            $this->field('logo', 'image', __('Logo')),
            $this->choice('size', __('Size'), ['normal' => __('Small'), 'large' => __('Large')]),
        ];
    }
}
