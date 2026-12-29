<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Ad;
use App\Models\Setting;

/** A place for an ad: one sold here if any is running, else the ad network's code. */
class AdSpot extends Block
{
    public function key(): string
    {
        return 'ad';
    }

    public function label(): string
    {
        return __('Ad');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [$this->choice('spot', __('Which spot'), Ad::spots())];
    }

    /** With nothing to show it takes no room, which the view sees to. */
    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        $spot = isset(Ad::spots()[$props['spot'] ?? '']) ? $props['spot'] : 'top';
        // Those sharing a spot take turns.
        $ad = Ad::running()->where('spot', $spot)->with('image')->inRandomOrder()->first();

        // Staff looking over the site are not readers, so they are not counted.
        if ($ad && ! auth()->user()?->can('staff')) {
            Ad::whereKey($ad->id)->toBase()->increment('views');
        }

        return ['ad' => $ad, 'code' => $ad ? '' : (string) (Setting::group('ads')['code_'.$spot] ?? ''), 'label' => Ad::spots()[$spot]];
    }
}
