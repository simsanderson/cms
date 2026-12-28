<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Support\VideoLink;

class Video extends Block
{
    public function key(): string
    {
        return 'video';
    }

    public function label(): string
    {
        return __('Video');
    }

    public function group(): string
    {
        return __('Basics');
    }

    public function fields(): array
    {
        return [
            $this->field('url', 'url', __('Address of a YouTube or Vimeo video')),
            $this->field('title', 'text', __('Title')),
        ];
    }

    public function data(array $props): array
    {
        // Only these two are ever framed, rebuilt from the video's number.
        return ['embed' => VideoLink::embed($props['url'] ?? null)];
    }
}
