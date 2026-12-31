<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\HistoryImport;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings past form entries and lesson notes over from an old site. */
class ImportHistory extends Command
{
    protected $signature = 'cms:import-history {folder : A folder holding plan.json and the exports it names}';

    public function getDescription(): string
    {
        return __('Bring past form entries and lesson notes over from an old site');
    }

    public function handle(HistoryImport $import): int
    {
        ini_set('memory_limit', '512M');
        set_time_limit(0);

        if (! CopyMode::on()) {
            $this->error(__('Turn on "This is a test site" first (Settings, Test site).'));

            return self::FAILURE;
        }

        try {
            foreach ($import->run((string) $this->argument('folder')) as $what => $count) {
                $this->line("$what: $count");
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
