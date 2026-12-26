<?php

namespace App\Console\Commands;

use App\Services\Installer;
use Illuminate\Console\Command;

class SetupSite extends Command
{
    protected $signature = 'cms:setup {url : The address of the site, with https://} {--name=CMS}';

    protected $description = 'Set up a new site: write site.php and create the database';

    public function handle(): int
    {
        if (file_exists(Installer::file())) {
            $this->error('site.php already exists. This site is already set up.');

            return self::FAILURE;
        }

        $settings = [
            'APP_NAME' => $this->option('name'),
            'APP_URL' => rtrim($this->argument('url'), '/'),
            'APP_KEY' => Installer::newKey(),
        ];

        Installer::write($settings);

        if (config('database.default') === 'sqlite' && ! file_exists($database = config('database.connections.sqlite.database'))) {
            touch($database);
            chmod($database, 0600);
        }

        return $this->call('migrate', ['--force' => true]);
    }
}
