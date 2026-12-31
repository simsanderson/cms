<?php

namespace App\Services;

use Closure;

/** The parts of a WordPress site, brought in the order they need each other. For the screen and the command line alike. */
class WordPressRun
{
    public const PARTS = ['media', 'pages', 'menus', 'posts', 'products', 'orders', 'events', 'members', 'questions'];

    /**
     * @param  array<string>  $only
     * @param  array<string>  $pages  only these pages, by the name in their old address
     * @param  Closure(string): void  $say  told what each part brought
     */
    public static function run(WordPressImport $import, array $only, Closure $say, bool $again = false, array $pages = [], ?string $numberField = null): void
    {
        $asked = fn (string ...$parts) => (bool) array_intersect($only, $parts);

        // Pages need to know where the files went, and menus where the pages did.
        if ($asked('media', 'pages', 'posts')) {
            $say(__('Files: :added brought, :had already here.', $import->media()));
        }

        if ($asked('pages', 'menus')) {
            $say(__('Pages: :added brought, :had already here, :members for members only.', $import->pages($again, $pages)));
        }

        if ($asked('menus')) {
            foreach ($import->menus() as $place => $links) {
                $say(__('Menu :place: :links links.', compact('place', 'links')));
            }
        }

        if ($asked('posts')) {
            $say(__('Posts: :added brought, :had already here.', $import->posts()));
        }

        // Before orders, so each past order finds its account.
        if ($asked('members')) {
            $say(__('Members: :added brought, :had already here.', (new MemberImport($import))->members($numberField)));
        }

        if ($asked('questions')) {
            $say(__('Questions and answers: :added brought, :had already here.', (new QuestionImport($import))->questions()));
        }

        $store = new StoreImport($import);

        if ($asked('products')) {
            $say(__('Products: :added brought, :had already here.', $store->products()));
        }

        if ($asked('orders')) {
            $say(__('Past orders: :added brought, :had already here.', $store->orders()));
        }

        if ($asked('events')) {
            $say(__('Events: :added brought, :had already here.', $store->events()));
        }
    }
}
