<?php

namespace App\Blocks\Types\Site;

use App\Blocks\Context;
use App\Blocks\SiteBlock;

class PageTitle extends SiteBlock
{
    public function key(): string
    {
        return 'page-title';
    }

    public function label(): string
    {
        return __('Title');
    }

    public function where(): array
    {
        return ['home', 'page', 'post', 'form', 'product', 'cart', 'checkout', 'order', 'register', 'account', 'course', 'event', 'sermon', 'writer', 'lesson', 'library', 'section', 'byline'];
    }

    public function data(array $props): array
    {
        $record = Context::get('record');
        $form = Context::get('form');

        return [
            'title' => $record ? $record->shown('title') : (Context::get('part')['title'] ?? \App\Support\Own::t($form?->name)),
            // A banner at the top already says what the page is, so the title is only read out.
            'hidden' => ($record->blocks[0]['type'] ?? null) === 'hero',
        ];
    }
}
