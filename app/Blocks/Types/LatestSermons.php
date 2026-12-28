<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Sermon;
use App\Support\SermonSection;

class LatestSermons extends Block
{
    public function key(): string
    {
        return 'sermons';
    }

    public function label(): string
    {
        return SermonSection::name() === __('Sermons') ? __('Latest sermons') : __('Latest: :name', ['name' => SermonSection::name()]);
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('count', __('How many'), ['1' => '1', '3' => '3', '6' => '6']),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        return ['sermons' => Sermon::with('image')->where('published', true)->latest('preached_on')->latest('id')
            ->limit(min(6, max(1, (int) ($props['count'] ?? 3))))->get()];
    }
}
