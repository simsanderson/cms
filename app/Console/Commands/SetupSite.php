<?php

namespace App\Console\Commands;

use App\Services\Installer;
use Illuminate\Support\Facades\DB;
use Illuminate\Console\Command;

class SetupSite extends Command
{
    protected $signature = 'cms:setup {url} {--name=CMS}';

    public function getDescription(): string
    {
        return __('Set up a new site: write site.php and create the database. Give its address, with https://');
    }

    public function handle(): int
    {
        if (file_exists(Installer::file())) {
            $this->error(__('site.php already exists. This site is already set up.'));

            return self::FAILURE;
        }

        $settings = [
            'APP_NAME' => $this->option('name'),
            'APP_URL' => rtrim($this->argument('url'), '/'),
            'APP_KEY' => Installer::newKey(),
        ];

        // A database chosen in the server's environment is left as it is.
        if (config('database.default') === 'sqlite' && ! getenv('DB_DATABASE')) {
            $settings['DB_DATABASE'] = Installer::databaseFile();
            config(['database.connections.sqlite.database' => database_path($settings['DB_DATABASE'])]);
            // Something may have opened the default file already.
            DB::purge('sqlite');
        }

        Installer::write($settings);

        return $this->call('migrate', ['--force' => true]);
    }
}
