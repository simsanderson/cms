<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The admin menu, top to bottom: daily work first. Every new screen goes in one of these groups,
 * in order within it. Settings is one page with tabs, at the foot.
 */
class Menu
{
    /** @return array<int, array{label: ?string, items: array<int, array{label: string, url: string, icon: string}>}> */
    public static function for(User $user): array
    {
        $gate = Gate::forUser($user);
        $item = fn (string $ability, string $label, string $path, string $icon) => $gate->allows($ability) ? ['label' => $label, 'url' => $path, 'icon' => $icon] : null;

        $groups = [
            [null, [$item('staff', __('Dashboard'), '/admin', 'home'), $item('owner', __('Companion'), '/admin/companion', 'sparkles')]],
            [__('Content'), [
                $item('content', __('Pages'), '/admin/pages', 'file'),
                $item('content', __('Posts'), '/admin/posts', 'newspaper'),
                $item('content', __('Sections'), '/admin/sections', 'layers'),
                $item('content', __('Bylines'), '/admin/bylines', 'pen'),
                $item('content', __('Events'), '/admin/events', 'calendar'),
                $item('content', SermonSection::name(), '/admin/sermons', 'mic'),
                $item('write', __('Blogs'), '/admin/blogs', 'pen'),
                $item('content', __('Media'), '/admin/media', 'image'),
            ]],
            [__('Reaching people'), [
                $item('content', __('Forms'), '/admin/forms', 'inbox'),
                $item('content', __('Announcements'), '/admin/announcements', 'megaphone'),
                $item('content', __('Newsletters'), '/admin/newsletters', 'mail'),
                $item('content', __('Ads'), '/admin/ads', 'megaphone'),
            ]],
            [__('Store'), [
                $item('users', __('Orders'), '/admin/orders', 'receipt'),
                $item('users', __('Products'), '/admin/products', 'package'),
                $item('users', __('Discount codes'), '/admin/discounts', 'percent'),
            ]],
            [__('Learning'), [
                $item('content', __('Applications'), '/admin/applications', 'inbox'),
                $item('mark', __('Grading'), '/admin/marking', 'check'),
                $item('mark', __('Questions'), '/admin/questions', 'inbox'),
                $item('content', __('Enrollments'), '/admin/enrollments', 'badge'),
                $item('content', __('Courses'), '/admin/courses', 'graduation'),
                $item('content', __('Programs'), '/admin/programs', 'layers'),
                $item('content', __('Videos'), '/admin/videos', 'video'),
                $item('content', __('Certificates'), '/admin/certificates', 'award'),
                $item('content', __('Payment plans'), '/admin/payment-plans', 'badge'),
                $item('content', __('Library subscriptions'), '/admin/subscriptions', 'badge'),
            ]],
            // Only where the site runs a school.
            [__('Academy'), \App\Services\Academy::on() ? [
                $item('mark', __('Classes'), '/admin/academy/classes', 'graduation'),
                $item('content', __('Terms'), '/admin/academy/terms', 'calendar'),
            ] : []],
            [__('People'), [
                $item('users', __('Users'), '/admin/users', 'users'),
                $item('users', __('Groups'), '/admin/groups', 'building'),
                $item('users', __('Member Levels'), '/admin/member-levels', 'badge'),
            ]],
            [__('Site'), [
                $item('content', __('Menus'), '/admin/menus', 'menu'),
                $item('users', __('Translations'), '/admin/translations', 'languages'),
            ]],
            [__('Connected sites'), [
                $item('sites', __('Connected Sites'), '/admin/connected-sites', 'globe'),
                $item('owner-sites', __('Circles'), '/admin/circles', 'circles'),
                $item('owner-sites', __('Activity'), '/admin/activity', 'clipboard'),
                $item('owner', __('AI changes'), '/admin/ai-changes', 'clipboard'),
                // Those screens are hidden without two-step sign-in, so say why.
                $user->role->managesUsers() && ! $user->hasTwoStepSignIn()
                    ? ['label' => __('Turn on two-step sign-in'), 'url' => '/admin/profile', 'icon' => 'lock'] : null,
            ]],
            [null, [$item('staff', __('Settings'), '/admin/settings', 'settings')]],
        ];

        return array_values(array_filter(array_map(
            fn (array $group) => ['label' => $group[0], 'items' => array_values(array_filter($group[1]))],
            $groups,
        ), fn (array $group) => $group['items'] !== []));
    }
}
