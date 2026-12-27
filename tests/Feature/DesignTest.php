<?php

use App\Enums\Role;
use App\Models\Page;
use App\Models\SavedBlock;
use App\Models\Setting;
use App\Models\Template;
use App\Services\SelfUpdate;
use App\Services\Theme;
use Illuminate\Support\Facades\File;

function plainPage(string $slug): Page
{
    return Page::create(['title' => ucfirst($slug), 'slug' => $slug, 'body' => '<p>Words</p>', 'published' => true]);
}

it('lays the site\'s changes over whichever style is chosen', function () {
    plainPage('about');
    $owner = person(Role::Owner);

    $this->actingAs($owner)->post('/admin/settings/design', ['design' => ['color' => ['accent' => ['#123456', null]], 'width' => ['content' => '50rem']]])->assertSessionHasNoErrors();
    $this->get('/about')->assertSee('--color-accent:light-dark(#123456,#b45309)', false)->assertSee('--width-content:50rem', false);

    // A colour that was not changed follows the style, the changed one stays.
    $this->post('/admin/settings/appearance', ['style' => 'ocean']);
    $this->get('/about')->assertSee('--color-accent:light-dark(#123456,#1d4ed8)', false);

    $this->post('/admin/settings/design', ['design' => []])->assertSessionHasNoErrors();
    $this->get('/about')->assertDontSee('#123456', false);
});

it('takes no design value that could break out of the style', function () {
    $this->actingAs(person(Role::Owner))->post('/admin/settings/design', ['design' => ['font' => ['body' => 'x;}</style><script>'], 'nonsense' => ['a' => 'b']]])
        ->assertSessionHasErrors('design.font.body');

    expect(Theme::site())->toBe([]);
    $this->actingAs(person(Role::Admin))->post('/admin/settings/design', ['design' => []])->assertForbidden();
});

it('gives one page its own look and leaves the rest alone', function () {
    $page = plainPage('camp');
    plainPage('about');
    $this->actingAs(person(Role::Editor));

    $sent = ['title' => 'Camp', 'slug' => 'camp', 'body' => '<p>Words</p>', 'published' => true];
    $this->put("/admin/pages/{$page->id}", $sent + ['design' => ['color' => ['background' => ['#fafad2', '#101010']]]])->assertSessionHasNoErrors();

    $this->get('/camp')->assertSee('#fafad2', false);
    $this->get('/about')->assertDontSee('#fafad2', false);

    $this->put("/admin/pages/{$page->id}", $sent + ['design' => ['text' => ['size' => 'huge']]])->assertSessionHasErrors('design.text.size');
    $this->put("/admin/pages/{$page->id}", $sent + ['design' => []])->assertSessionHasNoErrors();
    expect($page->refresh()->design)->toBeNull();
});

it('keeps a site\'s change when a newer theme no longer has what was changed', function () {
    $older = Theme::layer(['color' => []], ['color' => ['accent' => ['#123456', null]]]);

    expect($older['color']['accent'])->toBe(['#123456', '#123456']);
});

it('ships a theme that has everything a site may change, in every style', function () {
    foreach (array_keys(Theme::styles()) as $style) {
        $theme = Theme::style($style);

        foreach (Theme::fields() as $field) {
            expect($theme[$field['group']] ?? [])->toHaveKey($field['key']);
        }
    }
});

it('keeps a site\'s design and layouts through an update', function () {
    $page = plainPage('camp');
    $page->update(['design' => ['width' => ['content' => '50rem']]]);
    Setting::saveGroup('appearance', ['style' => 'forest']);
    Setting::saveGroup('design', ['color' => ['accent' => ['#123456', null]]]);
    Setting::saveGroup('header', ['sticky' => true]);
    Template::create(['type' => 'footer', 'blocks' => [['type' => 'copyright', 'props' => ['text' => 'Our Fellowship']]]]);
    SavedBlock::create(['name' => 'Mine', 'kind' => 'page', 'blocks' => [['type' => 'divider']]]);
    $kept = fn () => [Setting::orderBy('key')->get()->map->getAttributes()->all(), Template::all()->map->getAttributes()->all(), SavedBlock::all()->map->getAttributes()->all(), Page::all()->pluck('design')->all()];
    $before = $kept();

    // A new release, unpacked over a folder where the site has files of its own.
    $into = storage_path('framework/testing-design');
    File::deleteDirectory($into);

    foreach (['themes/plain/theme.json', 'themes/mine/theme.json', 'public/uploads/app-icons/a/icon-192.png'] as $file) {
        File::ensureDirectoryExists(dirname("$into/$file"));
        File::put("$into/$file", 'before');
    }

    $zip = new ZipArchive;
    $zip->open($release = storage_path('framework/testing-design.zip'), ZipArchive::CREATE | ZipArchive::OVERWRITE);
    foreach (['artisan', 'themes/plain/theme.json', 'public/uploads/app-icons/a/icon-192.png'] as $file) {
        $zip->addFromString($file, 'after');
    }
    $zip->close();
    SelfUpdate::unpack($release, $into);

    // The theme is the release's to change; the rest is the site's.
    expect(File::get("$into/themes/plain/theme.json"))->toBe('after')
        ->and(File::get("$into/themes/mine/theme.json"))->toBe('before')
        ->and(File::get("$into/public/uploads/app-icons/a/icon-192.png"))->toBe('before');

    // Then the first visit brings the database up to date.
    $marker = storage_path('framework/testing-design-version');
    @unlink($marker);
    config(['cms.auto_update' => true, 'cms.version_file' => $marker, 'cms.files_file' => $marker.'-files']);
    $this->get('/camp')->assertOk()->assertSee('--color-accent:light-dark(#123456,', false)->assertSee('--width-content:50rem', false)->assertSee('Our Fellowship');

    expect($kept())->toBe($before)->and(file_exists($marker))->toBeTrue();

    File::deleteDirectory($into);
    File::delete([$release, $marker, $marker.'.lock', $marker.'-files']);
});
