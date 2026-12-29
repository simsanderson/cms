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
            // A banner at the top, or a page heading of its own, already says what the page is: the title is left out.
            'hidden' => ($record->blocks[0]['type'] ?? null) === 'hero',
            'own' => self::headed($record?->blocks ?? []),
        ];
    }

    private static function headed(array $blocks): bool
    {
        foreach ($blocks as $block) {
            if (($block['type'] ?? null) === 'heading' && ($block['props']['level'] ?? null) === '1') {
                return true;
            }

            foreach ($block['slots'] ?? [] as $inside) {
                if (self::headed($inside)) {
                    return true;
                }
            }
        }

        return false;
    }
}
