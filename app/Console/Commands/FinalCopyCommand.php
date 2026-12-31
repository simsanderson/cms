<?php

namespace App\Console\Commands;

use App\Services\CopyMode;
use App\Services\FinalCopy;
use Illuminate\Console\Command;
use RuntimeException;

/** The last copy from an old site before the switch to this one. */
class FinalCopyCommand extends Command
{
    protected $signature = 'cms:final-copy {folder : A folder holding final.json and the exports it names} {--password-stdin : Read the application password from standard input}';

    public function getDescription(): string
    {
        return __('Bring over what is new or changed on an old site before switching to this one');
    }

    public function handle(FinalCopy $copy): int
    {
        ini_set('memory_limit', '1024M');
        set_time_limit(0);

        if (! CopyMode::on()) {
            $this->error(__('Turn on "This is a test site" first (Settings, Test site).'));

            return self::FAILURE;
        }

        $password = $this->option('password-stdin') ? trim((string) fgets(STDIN)) : (string) $this->secret(__('Application password on the old site'));

        try {
            $done = $copy->run((string) $this->argument('folder'), $password);
        } catch (RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        foreach ($done['counts'] as $part => $counts) {
            $this->line($part.': '.collect($counts)->map(fn (int $count, string $what) => "$what $count")->implode(', '));
        }

        $lists = [
            'changed' => __('Changed on the old site and left as it is here; look at these:'),
            'left_out' => __('Older than the first copy and not here, so left out:'),
            'left' => __('Could not be brought:'),
        ];

        foreach ($lists as $key => $heading) {
            if ($done[$key] !== []) {
                $this->warn($heading);
                array_map($this->line(...), $done[$key]);
            }
        }

        return self::SUCCESS;
    }
}
