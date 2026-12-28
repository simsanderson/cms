<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Services\Events;

class UpcomingEvents extends Block
{
    public function key(): string
    {
        return 'events';
    }

    public function label(): string
    {
        return __('Upcoming events');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('count', __('How many'), ['3' => '3', '1' => '1', '6' => '6', '9' => '9']),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        // One card to an event, at its next date.
        return ['rows' => app(Events::class)->upcoming(auth()->user(), min(9, max(1, (int) ($props['count'] ?? 3))), 1)];
    }
}
