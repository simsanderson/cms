<?php

namespace App\Http\Controllers;

use App\Services\Languages;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Installer;
use App\Services\StarterSite;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * First-run setup in the browser. Open to whoever reaches the site until it is finished,
 * so it closes for good once site.php exists, and refuses a database that already has accounts.
 */
class SetupController extends Controller
{
    public function show(Request $request): View
    {
        abort_unless(config('cms.needs_setup'), 404);

        Installer::setupCode();

        return view('setup', ['checks' => Installer::serverChecks(), 'address' => $request->root()]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless(config('cms.needs_setup'), 404);
        abort_if(in_array(false, Installer::serverChecks(), true), 422, __('The server check has not passed.'));

        if (! hash_equals(Installer::setupCode(), mb_strtolower(trim((string) $request->input('code'))))) {
            throw ValidationException::withMessages(['code' => __('That is not the code in storage/app/setup-code.php.')]);
        }

        $data = $request->validate([
            'db' => 'required|in:sqlite,mysql',
            'db_host' => 'required_if:db,mysql',
            'db_port' => 'required_if:db,mysql|nullable|integer',
            'db_name' => 'required_if:db,mysql',
            'db_user' => 'required_if:db,mysql',
            'db_password' => 'nullable|string',
            'site_name' => 'required|string|max:120',
            'site_url' => 'required|url:http,https',
            'name' => 'required|string|max:120',
            'email' => 'required|email|max:255',
            'password' => 'required|string|min:12|confirmed',
            'starter' => ['nullable', Rule::in(array_keys(StarterSite::all()))],
            'mail_host' => 'nullable|string',
            'mail_port' => 'required_with:mail_host|nullable|integer',
            'mail_username' => 'nullable|string',
            'mail_password' => 'nullable|string',
            'mail_from' => 'required_with:mail_host|nullable|email',
        ]);

        $settings = [
            'APP_NAME' => $data['site_name'],
            'APP_URL' => rtrim($data['site_url'], '/'),
            'APP_KEY' => Installer::newKey(),
            'DB_CONNECTION' => $data['db'],
        ];

        if ($data['db'] === 'mysql') {
            $settings += [
                'DB_HOST' => $data['db_host'],
                'DB_PORT' => (string) $data['db_port'],
                'DB_DATABASE' => $data['db_name'],
                'DB_USERNAME' => $data['db_user'],
                'DB_PASSWORD' => (string) ($data['db_password'] ?? ''),
            ];
        }

        if (Installer::folderIsOnShow($request->root()) || Installer::folderIsOnShow($settings['APP_URL'])) {
            throw ValidationException::withMessages(['site_url' => __('This host lets anyone read the files in the site folder. Point the site at the "public" folder inside it, then try again.')]);
        }

        if ($data['db'] === 'sqlite' && config('database.connections.sqlite.database') !== ':memory:') {
            $settings['DB_DATABASE'] = Installer::databaseFile();
            config(['database.connections.sqlite.database' => database_path($settings['DB_DATABASE'])]);
            DB::purge('sqlite');
        }

        $this->connect($settings);

        // Anything encrypted from here on must use the site's own key.
        config(['app.key' => $settings['APP_KEY']]);
        app()->forgetInstance('encrypter');
        Crypt::clearResolvedInstance('encrypter');

        // The language the wizard was read in becomes the site's.
        $language = app()->getLocale();

        try {
            Artisan::call('migrate', ['--force' => true]);

            DB::transaction(function () use ($data, $settings, $language) {
                Languages::useForSite($language);
                User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'role' => Role::Owner]);

                if (! empty($data['mail_host'])) {
                    Setting::saveGroup('mail', [
                        'host' => $data['mail_host'],
                        'port' => $data['mail_port'],
                        'username' => $data['mail_username'] ?? null,
                        'password' => $data['mail_password'] ?? null,
                        'from_address' => $data['mail_from'],
                        'from_name' => $settings['APP_NAME'],
                    ]);
                }

                Installer::write($settings);
            });
            @unlink(Installer::setupCodeFile());
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['db' => __('Setup did not finish: :reason', ['reason' => $e->getMessage()])]);
        }

        if (! empty($data['starter'])) {
            // The site is set up by now: a starter that fails is reported, and can be added from Settings.
            rescue(fn () => StarterSite::apply($data['starter'], User::where('email', $data['email'])->firstOrFail()));
        }

        return redirect('/admin/login');
    }

    /** Points the app at the chosen database and makes sure it can be used. */
    private function connect(array $settings): void
    {
        $name = $settings['DB_CONNECTION'];

        config(['database.default' => $name]);

        if ($name === 'mysql') {
            config([
                'database.connections.mysql.url' => null,
                'database.connections.mysql.host' => $settings['DB_HOST'],
                'database.connections.mysql.port' => $settings['DB_PORT'],
                'database.connections.mysql.database' => $settings['DB_DATABASE'],
                'database.connections.mysql.username' => $settings['DB_USERNAME'],
                'database.connections.mysql.password' => $settings['DB_PASSWORD'],
            ]);
            DB::purge('mysql');
        }

        try {
            $file = config('database.connections.sqlite.database');

            if ($name === 'sqlite' && $file !== ':memory:' && ! file_exists($file)) {
                touch($file);
                chmod($file, 0600);
            }

            DB::connection()->getPdo();
            $taken = Schema::hasTable('users') && User::query()->exists();
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['db' => __('Could not use that database: :reason', ['reason' => $e->getMessage()])]);
        }

        if ($taken) {
            throw ValidationException::withMessages(['db' => __('That database already has accounts. Use an empty one.')]);
        }
    }
}
