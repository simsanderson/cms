<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    $this->siteFile = storage_path('framework/testing-site.php');
    @unlink($this->siteFile);
    config(['cms.needs_setup' => true, 'cms.site_file' => $this->siteFile]);
});

afterEach(fn () => @unlink($this->siteFile));

function answers(array $changes = []): array
{
    return $changes + [
        'db' => 'sqlite', 'site_name' => 'New Site', 'site_url' => 'https://new.test/',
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

test('a database that already has accounts is refused', function () {
    person(Role::Member);

    $this->post('/setup', answers())->assertSessionHasErrors('db');

    expect(file_exists($this->siteFile))->toBeFalse()->and(User::count())->toBe(1);
});

test('a database that cannot be reached is reported and nothing is written', function () {
    $this->post('/setup', answers(['db' => 'mysql', 'db_host' => '127.0.0.1', 'db_port' => 1, 'db_name' => 'x', 'db_user' => 'x']))
        ->assertSessionHasErrors('db');

    expect(file_exists($this->siteFile))->toBeFalse();
    config(['database.default' => 'sqlite']);
});
