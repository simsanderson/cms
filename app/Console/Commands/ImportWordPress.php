<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\WordPressImport;
use App\Services\WordPressRun;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings an old WordPress site's files, pages and menus into this one. */
class ImportWordPress extends Command
{
    protected $signature = 'cms:import-wordpress {address : The old site, starting with https://}
        {--user= : A user there, to see what only they may} {--password-stdin : Read the application password from standard input}
        {--only=media,pages,menus,posts : What to bring: media, pages, menus, posts, products, orders, events, members, questions}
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
            WordPressRun::run($import, $only, fn (string $line) => $this->info($line), (bool) $this->option('again'), (array) $this->option('page'), $this->option('number-field'));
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
