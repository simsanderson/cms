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
            [null, [$item('staff', __('Dashboard'), '/admin', 'home'), $item('money', __('Money'), '/admin/money', 'wallet'), $item('owner', __('Companion'), '/admin/companion', 'bot')]],
            [__('Content'), [
                $item('content', __('Pages'), '/admin/pages', 'file'),
                $item('content', __('Posts'), '/admin/posts', 'newspaper'),
                $item('content', __('Comments'), '/admin/comments', 'comment'),
                $item('content', __('Events'), '/admin/events', 'calendar'),
                $item('content', SermonSection::name(), '/admin/sermons', 'mic'),
                $item('write', __('Blogs'), '/admin/blogs', 'rss'),
                $item('content', __('Media'), '/admin/media', 'image'),
                $item('content', __('Sections'), '/admin/sections', 'layers'),
                $item('content', __('Bylines'), '/admin/bylines', 'signature'),
                $item('content', __('Trash'), '/admin/trash', 'trash'),
            ]],
            [__('Reaching people'), [
                $item('forms', __('Forms'), '/admin/forms', 'inbox'),
                $item('forms', __('Appointments'), '/admin/appointments', 'booking'),
                $item('forms', __('Announcements'), '/admin/announcements', 'megaphone'),
                $item('content', __('Newsletters'), '/admin/newsletters', 'mail'),
                $item('content', __('Ads'), '/admin/ads', 'ad'),
            ]],
            [__('Store'), [
                $item('orders', __('Orders'), '/admin/orders', 'receipt'),
                $item('store', __('Products'), '/admin/products', 'package'),
                $item('store', __('Discount codes'), '/admin/discounts', 'percent'),
                $item('store', __('Gift cards'), '/admin/gift-cards', 'gift'),
                $item('store', __('Reviews'), '/admin/reviews', 'star'),
            ]],
            [__('Learning'), [
                $item('learning', __('Applications'), '/admin/applications', 'applicant'),
                $item('mark', __('Grading'), '/admin/marking', 'check'),
                $item('mark', __('Questions'), '/admin/questions', 'help'),
                $item('learning', __('Enrollments'), '/admin/enrollments', 'enrolled'),
                $item('courses', __('Courses'), '/admin/courses', 'graduation'),
                $item('courses', __('Programs'), '/admin/programs', 'library'),
                $item('courses', __('Video library'), '/admin/videos', 'video'),
                $item('learning', __('Certificates'), '/admin/certificates', 'award'),
                $item('money', __('Payment plans'), '/admin/payment-plans', 'due'),
                $item('money', __('Library subscriptions'), '/admin/subscriptions', 'repeat'),
            ]],
            // Only where the site runs a school.
            [__('Academy'), \App\Services\Academy::on() ? [
                $item('classes', __('Classes'), '/admin/academy/classes', 'class'),
                $item('learning', __('Terms'), '/admin/academy/terms', 'terms'),
                $item('money', __('Tuition'), '/admin/academy/tuition', 'wallet'),
                $item('dorms', __('Dorms'), '/admin/academy/dorms', 'bed'),
            ] : []],
            [__('People'), [
                $item('users', __('Users'), '/admin/users', 'users'),
                $item('users', __('Groups'), '/admin/groups', 'building'),
                $item('users', __('Member levels'), '/admin/member-levels', 'badge'),
            ]],
            [__('Site'), [
                $item('content', __('Menus'), '/admin/menus', 'menu'),
                $item('content', __('Broken links'), '/admin/broken-links', 'unlink'),
                $item('users', __('Translations'), '/admin/translations', 'languages'),
            ]],
            [__('Connected sites'), [
                $item('sites', __('Connected sites'), '/admin/connected-sites', 'globe'),
                $item('owner-sites', __('Circles'), '/admin/circles', 'circles'),
                $item('owner-sites', __('Activity'), '/admin/activity', 'activity'),
                $item('owner', __('AI changes'), '/admin/ai-changes', 'sparkles'),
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
