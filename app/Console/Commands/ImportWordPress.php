<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\WordPressImport;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings an old WordPress site's files, pages and menus into this one. */
class ImportWordPress extends Command
{
    protected $signature = 'cms:import-wordpress {address : The old site, starting with https://}
        {--user= : A user there, to see what only they may} {--password-stdin : Read the application password from standard input}
        {--only=media,pages,menus : What to bring} {--again : Write over pages brought before} {--page=* : Only these pages, by the name in their old address}';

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
            $this->warn(__('This site is not marked as a copy being worked on (Settings, Mail).'));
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
            $files = $import->media();
            $this->info(__('Files: :added brought, :had already here.', $files));

            if (in_array('pages', $only, true) || in_array('menus', $only, true)) {
                $pages = $import->pages((bool) $this->option('again'), (array) $this->option('page'));
                $this->info(__('Pages: :added brought, :had already here, :members for members only.', $pages));
            }

            if (in_array('menus', $only, true)) {
                foreach ($import->menus() as $place => $links) {
                    $this->info(__('Menu :place: :links links.', compact('place', 'links')));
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
