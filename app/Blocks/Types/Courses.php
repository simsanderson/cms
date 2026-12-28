<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Course;

/** A row of courses: the most taken, the newest or one category. */
class Courses extends Block
{
    public function key(): string
    {
        return 'courses';
    }

    public function label(): string
    {
        return __('Course row');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->choice('show', __('Which courses'), ['popular' => __('Most taken'), 'newest' => __('Newest'), 'category' => __('One category')]),
            $this->field('category', 'text', __('Category')),
            $this->choice('count', __('How many'), ['3' => '3', '6' => '6', '9' => '9']),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        $show = $props['show'] ?? 'popular';
        $query = Course::offered(auth()->user())->with('image');

        if ($show === 'category') {
            $query->where('category', (string) ($props['category'] ?? ''));
        } elseif ($show === 'popular') {
            $query->withCount('enrollments')->orderByDesc('enrollments_count');
        }

        return ['courses' => $query->latest('id')->limit(min(9, max(1, (int) ($props['count'] ?? 3))))->get()];
    }
}
