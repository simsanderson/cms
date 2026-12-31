<?php

use App\Models\Page;
use App\Services\Theme;
use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    $this->siteFile = storage_path('framework/testing-site.php');
    @unlink($this->siteFile);
    $this->codeFile = storage_path('framework/testing-setup-code.php');
    file_put_contents($this->codeFile, "<?php\n// Setup code: abc123\n");
    config(['cms.needs_setup' => true, 'cms.site_file' => $this->siteFile, 'cms.setup_code_file' => $this->codeFile]);
    Illuminate\Support\Facades\Http::fake(['*' => Illuminate\Support\Facades\Http::response('', 404)]);
});

afterEach(function () {
    // The wizard makes a real database file; take away the one this test made.
    if (is_file($this->siteFile) && ($name = (require $this->siteFile)['DB_DATABASE'] ?? null)) {
        @unlink(database_path($name));
    }

    @unlink($this->siteFile);
    @unlink($this->codeFile);
});

function answers(array $changes = []): array
{
    return $changes + [
        'code' => 'abc123', 'db' => 'sqlite', 'site_name' => 'New Site', 'site_url' => 'https://new.test/',
        'name' => 'Owner', 'email' => 'owner@new.test',
        'password' => 'test-only-password', 'password_confirmation' => 'test-only-password',
    ];
}

test('a new site sends every address to the wizard', function () {
    $this->get('/')->assertRedirect('/setup');
    $this->get('/admin')->assertRedirect('/setup');
    $this->get('/setup')->assertOk()->assertSee('Server check');
});

test('the wizard is gone once the site is set up', function () {
    config(['cms.needs_setup' => false]);

    $this->get('/setup')->assertNotFound();
    $this->post('/setup', answers())->assertNotFound();
});

test('finishing the wizard writes site.php, the owner and the mail settings', function () {
    $this->post('/setup', answers(['mail_host' => 'smtp.new.test', 'mail_port' => 587, 'mail_from' => 'a@new.test']))
        ->assertRedirect('/admin/login');

    $settings = require $this->siteFile;

    expect($settings['APP_NAME'])->toBe('New Site')
        ->and($settings['APP_URL'])->toBe('https://new.test')
        ->and($settings['APP_KEY'])->toStartWith('base64:')
        ->and(User::sole()->role)->toBe(Role::Owner)
        ->and(Setting::group('mail')['host'])->toBe('smtp.new.test');
});

test('the wizard can begin the site from a starter', function () {
    $this->post('/setup', answers(['starter' => 'church']))->assertRedirect('/admin/login');

    expect(Theme::name())->toBe('church')->and(Page::where('is_home', true)->value('slug'))->toBe('home');
});

test('a database that already has accounts is refused', function () {
    person(Role::Member);

    $this->post('/setup', answers())->assertSessionHasErrors('db');

    expect(file_exists($this->siteFile))->toBeFalse()->and(User::count())->toBe(1);
    // It reads the accounts it just made through SQLite, so it only means something when the tests run on that.
})->skip(fn () => config('database.default') !== 'sqlite');

test('a database that cannot be reached is reported and nothing is written', function () {
    // The wizard points the app at what was typed; the tests may be running on MySQL themselves.
    $database = config('database');


    $this->post('/setup', answers(['db' => 'mysql', 'db_host' => '127.0.0.1', 'db_port' => 1, 'db_name' => 'x', 'db_user' => 'x']))
        ->assertSessionHasErrors('db');

    expect(file_exists($this->siteFile))->toBeFalse();
    config(['database' => $database]);
    Illuminate\Support\Facades\DB::purge('mysql');
});

test('the wizard needs the code from the site folder', function () {
    $this->post('/setup', answers(['code' => 'wrong']))->assertSessionHasErrors('code');

    expect(file_exists($this->siteFile))->toBeFalse();
});
