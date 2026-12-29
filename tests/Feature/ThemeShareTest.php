<?php

use App\Enums\Role;
use App\Models\Template;
use App\Services\Design;
use App\Services\ThemePackage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** A look with its own header holding a picture. */
function dressed(): void
{
    Storage::disk('uploads')->put('logo.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhWpXqQAAAABJRU5ErkJggg=='));
    Design::publish('look', ['theme' => 'church', 'style' => 'plain', 'design' => []]);
    Design::publish('template:header', ['blocks' => [['id' => 'a', 'type' => 'image', 'props' => ['src' => '/uploads/logo.png']]]]);
}

beforeEach(fn () => Storage::fake('uploads'));

test('a downloaded theme comes back as drafts, with its pictures, and publishes when asked', function () {
    dressed();
    $owner = person(Role::Owner);
    $path = app(ThemePackage::class)->export();
    Template::query()->delete();
    Design::publish('look', ['theme' => 'store', 'style' => 'plain', 'design' => []]);

    $this->actingAs($owner)->post('/admin/settings/theme/import', ['file' => new UploadedFile($path, 'theme.zip', 'application/zip', null, true)])->assertSessionHasNoErrors();
    expect(Design::live('look')['theme'])->toBe('store')->and(Design::draft('look')['theme'])->toBe('church')->and(Template::count())->toBe(0);

    $this->post('/admin/settings/theme/publish')->assertSessionHasNoErrors();
    $picture = Template::where('type', 'header')->sole()->blocks[0]['props']['src'];
    expect(Design::live('look')['theme'])->toBe('church')->and($picture)->not->toBe('/uploads/logo.png')->toEndWith('.png')->and(Design::drafts())->toBe([]);
});

test('a theme from a connected site waits as a draft, and only from one allowed to send', function () {
    dressed();
    $package = app(ThemePackage::class)->make();
    Design::publish('look', ['theme' => 'store', 'style' => 'plain', 'design' => []]);
    $site = siteNamed('friend');

    $this->withToken('friend')->postJson('/api/theme', $package)->assertForbidden();
    $site->forceFill(['may_send_content' => true])->save();
    $this->withToken('friend')->postJson('/api/theme', $package)->assertOk();

    expect(Design::live('look')['theme'])->toBe('store')->and(Design::draft('look')['theme'])->toBe('church');
});

test('only the owner moves a theme, and a stray file is refused', function () {
    $this->actingAs(person(Role::Admin))->get('/admin/settings/theme/export')->assertForbidden();
    $this->actingAs(person(Role::Owner))->post('/admin/settings/theme/import', ['file' => UploadedFile::fake()->create('x.zip', 1, 'application/zip')])->assertSessionHasErrors('file');
});
