<?php

use App\Enums\Role;
use App\Filament\Pages\Translations;
use App\Models\Page;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\Languages;
use App\Services\StringCatalog;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('the catalog lists our strings and the ones the admin software ships', function () {
    $strings = app(StringCatalog::class)->all();

    expect($strings['Translations']['source'])->toBe('site')
        ->and($strings['Draft: only editors can see this page.']['source'])->toBe('site')
        ->and($strings['filament-panels::layout.actions.logout.label']['english'])->toBe('Sign out')
        ->and(app(StringCatalog::class)->in('es')['filament-panels::layout.actions.logout.label']['status'])->toBe('done')
        ->and(app(StringCatalog::class)->in('es')['Translations']['status'])->toBe('missing');
});

test('reworded and translated strings are what the site shows', function () {
    Translation::put('en', 'Content', 'Writing');
    Translation::put('es', 'Pages', 'Páginas', 'Pages');
    Translation::put('en', 'filament-panels::layout.actions.logout.label', 'Leave');

    expect(__('Content'))->toBe('Writing')->and(__('filament-panels::layout.actions.logout.label'))->toBe('Leave');

    app()->setLocale('es');
    // A language without its own wording falls back to the reworded English.
    expect(__('Content'))->toBe('Writing')->and(__('Pages'))->toBe('Páginas');
});

test('the menu and pages follow the language a person picks, and changed English is flagged', function () {
    Languages::add('es');
    Translation::put('es', 'Content', 'Contenido', 'Content');
    Translation::put('es', 'pages', 'páginas', 'pages');

    $this->get('/language/es')->assertRedirect()->assertCookie('locale', 'es');
    $this->get('/language/xx')->assertNotFound();

    Page::create(['title' => 'Hola', 'slug' => 'hola', 'published' => true]);
    $this->withCookie('locale', 'es')->get('/hola')->assertSee('lang="es"', false);

    $this->actingAs(person(Role::Owner, twoStep: true))->withCookie('locale', 'es')->get('/admin')
        ->assertSeeInOrder(['Contenido', 'Páginas']);

    Translation::put('en', 'Content', 'Writing');
    expect(app(StringCatalog::class)->in('es')['Content']['status'])->toBe('outdated');
});

test('missing strings are translated on request, keeping placeholders', function () {
    Languages::add('es');
    Setting::saveGroup('translator', ['key' => 'test-key']);
    Http::fake(['openrouter.ai/*' => function ($request) {
        $strings = json_decode($request['messages'][1]['content'], true);
        // Drops every placeholder, so strings that have one must be refused.
        $answer = array_map(fn ($text) => 'ES '.preg_replace('/:\w+/', '', $text), $strings);

        return Http::response(['choices' => [['message' => ['content' => "```json\n".json_encode((object) $answer)."\n```"]]]]);
    }]);
    $this->actingAs(person(Role::Owner));

    Livewire::test(Translations::class)->assertOk()->callAction('translateMissing');

    app()->setLocale('es');
    expect(Translation::where('locale', 'es')->count())->toBeGreaterThan(20)
        ->and(Translation::where('locale', 'es')->where('key', ':name answered')->exists())->toBeFalse();
});

test('a string is edited in English and each language together, and strings can be added', function () {
    Languages::add('es');
    $this->actingAs(person(Role::Admin));

    $page = Livewire::test(Translations::class)
        ->callAction('addString', ['english' => 'Welcome home'])
        ->searchTable('Welcome home')
        ->assertSee('Welcome home');

    $page->callTableAction('edit', sha1('Welcome home'), ['en' => 'Welcome home', 'es' => 'Bienvenido'])
        ->assertHasNoTableActionErrors();

    app()->setLocale('es');
    expect(__('Welcome home'))->toBe('Bienvenido');
});

test('only owners and admins manage translations', function () {
    $this->actingAs(person(Role::Editor))->get(Translations::getUrl())->assertForbidden();
});
