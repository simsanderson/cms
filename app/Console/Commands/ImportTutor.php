<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\TutorImport;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings courses and students over from a Tutor LMS export. */
class ImportTutor extends Command
{
    protected $signature = 'cms:import-tutor {export : The zip made by Tutor LMS} {plan : A JSON file naming the site, programs, levels and accounts}';

    public function getDescription(): string
    {
        return __('Bring courses and students over from a Tutor LMS export');
    }

    public function handle(TutorImport $import): int
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        // Accounts and marked work arrive; a live site would be writing to people about them.
        if (! CopyMode::on()) {
            $this->error(__('Mark this site as a copy being worked on first (Settings, Mail).'));

            return self::FAILURE;
        }

        $plan = json_decode((string) @file_get_contents((string) $this->argument('plan')), true);

        try {
            if (! is_array($plan)) {
                throw new RuntimeException(__('The plan file could not be read.'));
            }

            $done = $import->run((string) $this->argument('export'), $plan);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($done['counts'] as $what => $count) {
            $this->line("$what: $count");
        }

        foreach ($done['left'] as $address) {
            $this->warn(__('Not brought: :address', compact('address')));
        }

        return self::SUCCESS;
    }
}
