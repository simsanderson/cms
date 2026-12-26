<?php

use App\Enums\Role;
use App\Services\SelfUpdate;
use App\Services\Updater;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    $this->marker = storage_path('framework/testing-version');
    @unlink($this->marker);
    config(['cms.auto_update' => true, 'cms.version_file' => $this->marker, 'cms.files_file' => $this->marker.'-files']);
});

afterEach(function () {
    @unlink($this->marker);
    @unlink($this->marker.'.lock');
    @unlink($this->marker.'-files');
});

test('the first visit after new files brings the site up to date, once', function () {
    $this->get('/admin/login')->assertOk();

    expect(file_get_contents($this->marker))->toBe(Updater::version());
});

test('a failed update says so instead of serving a half-updated site', function () {
    config(['cms.version_file' => storage_path('no-such-folder/version')]);

    $this->get('/admin/login')->assertStatus(503);
});

function fakeRelease(string $version): void
{
    Http::fake([
        'api.github.com/*' => Http::response(['assets' => [
            ['name' => 'cms-update.zip', 'browser_download_url' => 'https://dl.test/cms-update.zip'],
            ['name' => 'version.txt', 'browser_download_url' => 'https://dl.test/version.txt'],
        ]]),
        'dl.test/version.txt' => Http::response("$version\n"),
    ]);
}

test('only the owner sees updates, and a newer release is offered', function () {
    fakeRelease('abcdef1234567');

    $this->actingAs(person(Role::Admin))->get('/admin/settings?tab=updates')->assertInertia(fn ($page) => $page->where('updates', null));
    $this->post('/admin/settings/updates/install')->assertForbidden();
    $this->actingAs(person(Role::Owner))->get('/admin/settings?tab=updates')->assertInertia(fn ($page) => $page->where('updates.available', true));
});

test('unpacking an update never writes the files that belong to the site', function () {
    $into = storage_path('framework/testing-unpack');
    File::deleteDirectory($into);
    File::ensureDirectoryExists($into);
    file_put_contents("$into/site.php", 'mine');

    $zip = new ZipArchive;
    $zip->open($file = storage_path('framework/testing-update.zip'), ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (['artisan', 'app/New.php', 'site.php', '.htaccess', 'database/database.sqlite', 'storage/app/x'] as $name) {
        $zip->addFromString($name, 'theirs');
    }
    $zip->close();

    SelfUpdate::unpack($file, $into);

    expect(file_get_contents("$into/site.php"))->toBe('mine')
        ->and(file_exists("$into/app/New.php"))->toBeTrue()
        ->and(file_exists("$into/.htaccess"))->toBeFalse()
        ->and(file_exists("$into/database/database.sqlite"))->toBeFalse()
        ->and(file_exists("$into/storage/app/x"))->toBeFalse();

    File::deleteDirectory($into);
    unlink($file);
});

test('an update deletes what the last package shipped and this one does not, and nothing else', function () {
    foreach (['testing-dropped.txt', 'testing-own.txt'] as $name) {
        file_put_contents(base_path($name), 'x');
    }
    file_put_contents($this->marker.'-files', "testing-dropped.txt\nsite.php\n../outside");
    $listed = base_path('files.txt');
    file_put_contents($listed, "artisan\n");

    try {
        $this->get('/admin/login')->assertOk();

        expect(file_exists(base_path('testing-dropped.txt')))->toBeFalse()
            ->and(file_exists(base_path('testing-own.txt')))->toBeTrue();
    } finally {
        @unlink($listed);
        @unlink(base_path('testing-own.txt'));
    }
});
