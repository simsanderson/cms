<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\MemberImport;
use App\Services\QuestionImport;
use App\Services\StoreImport;
use App\Services\WordPressImport;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings an old WordPress site's files, pages and menus into this one. */
class ImportWordPress extends Command
{
    protected $signature = 'cms:import-wordpress {address : The old site, starting with https://}
        {--user= : A user there, to see what only they may} {--password-stdin : Read the application password from standard input}
        {--only=media,pages,menus : What to bring: media, pages, menus, products, orders, events, members, questions}
        {--number-field= : With members, the old account field that holds each member number} {--again : Write over pages brought before} {--page=* : Only these pages, by the name in their old address}';

    public function getDescription(): string
    {
        return __('Bring files, pages and menus over from a WordPress site');
    }

    public function handle(WordPressImport $import): int
    {
        // Cutting the small copies of large pictures takes room.
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        if (! CopyMode::on()) {
            $this->warn(__('This site is not marked as a test site (Settings, Test site).'));
        }

        $user = $this->option('user');
        $password = null;

        if ($user) {
            $password = $this->option('password-stdin') ? trim((string) fgets(STDIN)) : (string) $this->secret(__('Application password on the old site'));
        }

        $only = explode(',', (string) $this->option('only'));

        try {
            $import->from((string) $this->argument('address'), $user, $password);
            // Pages need to know where the files went, and menus where the pages did.
            if (in_array('media', $only, true) || in_array('pages', $only, true)) {
                $files = $import->media();
                $this->info(__('Files: :added brought, :had already here.', $files));
            }

            if (in_array('pages', $only, true) || in_array('menus', $only, true)) {
                $pages = $import->pages((bool) $this->option('again'), (array) $this->option('page'));
                $this->info(__('Pages: :added brought, :had already here, :members for members only.', $pages));
            }

            if (in_array('menus', $only, true)) {
                foreach ($import->menus() as $place => $links) {
                    $this->info(__('Menu :place: :links links.', compact('place', 'links')));
                }
            }

            // Before orders, so each past order finds its account.
            if (in_array('members', $only, true)) {
                $this->info(__('Members: :added brought, :had already here.', (new MemberImport($import))->members($this->option('number-field'))));
            }

            if (in_array('questions', $only, true)) {
                $this->info(__('Questions and answers: :added brought, :had already here.', (new QuestionImport($import))->questions()));
            }

            if (array_intersect($only, ['products', 'orders', 'events'])) {
                $store = new StoreImport($import);

                if (in_array('products', $only, true)) {
                    $this->info(__('Products: :added brought, :had already here.', $store->products()));
                }

                if (in_array('orders', $only, true)) {
                    $this->info(__('Past orders: :added brought, :had already here.', $store->orders()));
                }

                if (in_array('events', $only, true)) {
                    $this->info(__('Events: :added brought, :had already here.', $store->events()));
                }
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($import->left as $one) {
            $this->line(__('Not brought: :what', ['what' => $one]));
        }

        return self::SUCCESS;
    }
}
