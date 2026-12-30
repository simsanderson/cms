<?php

namespace App\Console\Commands;

use App\Services\TaxFiles;
use Illuminate\Console\Command;
use Throwable;

/** Gets a state's sales tax files, or reads ones already saved. */
class TaxFilesCommand extends Command
{
    protected $signature = 'cms:tax-files {state : Two letters, such as OK} {--rates= : A rate file already saved} {--boundary= : A boundary file already saved}';

    public function getDescription(): string
    {
        return __('Get a state’s sales tax rates for every ZIP code');
    }

    public function handle(TaxFiles $files): int
    {
        ini_set('memory_limit', '512M');
        $state = strtoupper((string) $this->argument('state'));

        try {
            $done = $this->option('rates') && $this->option('boundary')
                ? $files->load($state, (string) $this->option('rates'), (string) $this->option('boundary'))
                : $files->fetch($state);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($done as $what => $count) {
            $this->line("$what: $count");
        }

        return self::SUCCESS;
    }
}
