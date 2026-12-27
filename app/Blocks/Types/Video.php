<?php

namespace App\Blocks\Types;

use App\Blocks\Block;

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
        $url = (string) ($props['url'] ?? '');

        // Only these two are ever framed, rebuilt from the video's number.
        return ['embed' => match (true) {
            (bool) preg_match('~(?:youtube\.com/(?:watch\?v=|embed/|live/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $url, $found) => 'https://www.youtube-nocookie.com/embed/'.$found[1],
            (bool) preg_match('~vimeo\.com/(?:video/)?([0-9]{6,12})~', $url, $found) => 'https://player.vimeo.com/video/'.$found[1],
            default => null,
        }];
    }
}
