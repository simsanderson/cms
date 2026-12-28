<?php

namespace App\Blocks\Types;

use App\Blocks\Block;
use App\Models\Course;

/** A box that looks through the courses, with their categories under it. */
class CourseSearch extends Block
{
    public function key(): string
    {
        return 'course-search';
    }

    public function label(): string
    {
        return __('Course search');
    }

    public function group(): string
    {
        return __('From your site');
    }

    public function fields(): array
    {
        return [
            $this->field('title', 'text', __('Title')),
            $this->field('text', 'textarea', __('Text')),
        ];
    }

    public function isEmpty(array $props): bool
    {
        return false;
    }

    public function data(array $props): array
    {
        return ['categories' => Course::categories(auth()->user())];
    }
}
