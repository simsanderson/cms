<?php

namespace App\Blocks\Types\Site;

use App\Blocks\SiteBlock;

class MainMenu extends SiteBlock
{
    public function key(): string
    {
        return 'main-menu';
    }

    public function label(): string
    {
        return __('Main menu');
    }

    public function where(): array
    {
        return ['header'];
    }

    public function bare(array $props): bool
    {
        return true;
    }

    public function fields(): array
    {
        return [
            $this->choice('submenus', __('Submenus'), ['list' => __('As a list'), 'panel' => __('As a wide panel')]),
        ];
    }
}
