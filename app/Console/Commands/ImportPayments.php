<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\PaymentImport;
use Illuminate\Console\Command;
use RuntimeException;

/** Brings an old site's membership payments over as past orders. */
class ImportPayments extends Command
{
    protected $signature = 'cms:import-payments {export : The orders file exported from Paid Memberships Pro} {--timezone=UTC : The old site’s time zone}';

    public function getDescription(): string
    {
        return __('Bring membership payments over from an old site as past orders');
    }

    public function handle(PaymentImport $import): int
    {
        ini_set('memory_limit', '512M');
        set_time_limit(0);

        if (! CopyMode::on()) {
            $this->error(__('Turn on "This is a test site" first (Settings, Test site).'));

            return self::FAILURE;
        }

        try {
            foreach ($import->run((string) $this->argument('export'), (string) $this->option('timezone')) as $what => $count) {
                $this->line("$what: $count");
            }
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
