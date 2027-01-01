<?php

namespace App\Support;

use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\AppIcon;
use App\Services\MailConfig;

/** What a new site needs, shown to its owner until it is done or put away. */
class FirstSteps
{
    /** @return list<array{label: string, url: string, done: bool}> */
    public static function for(User $user): array
    {
        $kept = Setting::group('checklist');

        if (! $user->can('owner') || ! empty($kept['hidden'])) {
            return [];
        }

        $steps = array_map(fn (array $one) => ['label' => $one[0], 'url' => $one[1], 'done' => (bool) $one[2]], [
            [__('Give the site its name and icon'), '/admin/settings?tab=icon', filled(AppIcon::saved()['folder'] ?? null)],
            [__('Make a home page and publish it'), '/admin/pages', Page::where('is_home', true)->where('published', true)->exists()],
            [__('Choose how the site looks'), '/admin/settings?tab=appearance', Setting::find('appearance') !== null || Setting::find('design') !== null],
            [__('Arrange the menu'), '/admin/menus', MenuItem::exists()],
            [__('Set up email, so the site can write to people'), '/admin/settings?tab=mail', MailConfig::ready()],
            [__('Turn on two-step sign-in'), '/admin/profile', $user->hasTwoStepSignIn()],
            [__('Download a first backup'), '/admin/settings?tab=backup', ! empty($kept['backup_at'])],
        ]);

        return in_array(false, array_column($steps, 'done'), true) ? $steps : [];
    }
}
