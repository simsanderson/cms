<?php

use App\Enums\Role;
use App\Models\Page;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\Languages;
use App\Services\StringCatalog;
use Illuminate\Support\Facades\Http;

test('the catalog lists our strings, from the server and the screens, and the built-in ones', function () {
    $strings = app(StringCatalog::class)->all();

    expect($strings['Translations']['source'])->toBe('site')
        ->and($strings['Draft: only editors can see this page.']['source'])->toBe('site')
        ->and($strings['Sign out']['source'])->toBe('site')
        ->and($strings['validation.required']['source'])->toBe('software')
        ->and(app(StringCatalog::class)->in('es')['Translations']['status'])->toBe('missing');
});

test('reworded and translated strings are what the site shows', function () {
    Translation::put('en', 'Content', 'Writing');
    Translation::put('es', 'Pages', 'Páginas', 'Pages');
    Translation::put('en', 'Sign out', 'Leave');

    expect(__('Content'))->toBe('Writing')->and(__('Sign out'))->toBe('Leave');

    app()->setLocale('es');
    // A language without its own wording falls back to the reworded English.
    expect(__('Content'))->toBe('Writing')->and(__('Pages'))->toBe('Páginas');
});

test('the menu and pages follow the language a person picks, and changed English is flagged', function () {
    Languages::add('es');
    Translation::put('es', 'Content', 'Contenido', 'Content');
    Translation::put('es', 'pages', 'páginas', 'pages');

    $this->get('/language/es')->assertRedirect()->assertPlainCookie('locale', 'es');
    $this->get('/language/xx')->assertNotFound();

    Page::create(['title' => 'Hola', 'slug' => 'hola', 'published' => true]);
    $this->withUnencryptedCookie('locale', 'es')->get('/hola')->assertSee('lang="es"', false);

    $this->actingAs(person(Role::Owner, twoStep: true))->withUnencryptedCookie('locale', 'es')->get('/admin')
        ->assertInertia(fn ($page) => $page->where('menu.1.label', 'Contenido')->where('menu.1.items.0.label', 'Pages'));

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

    $this->post('/admin/translations/missing')->assertRedirect();

    app()->setLocale('es');
    expect(Translation::where('locale', 'es')->count())->toBeGreaterThan(20)
        ->and(Translation::where('locale', 'es')->where('key', ':name answered')->exists())->toBeFalse();
});

test('a string is edited in English and each language together, and strings can be added', function () {
    Languages::add('es');
    $this->actingAs(person(Role::Admin));

    $this->post('/admin/translations', ['english' => 'Welcome home'])->assertSessionHasNoErrors();
    $this->get('/admin/translations?search=Welcome+home')->assertInertia(fn ($page) => $page->has('rows', 1));
    $this->put('/admin/translations/'.sha1('Welcome home'), ['en' => 'Welcome home', 'wording' => ['es' => 'Bienvenido']])->assertSessionHasNoErrors();

    app()->setLocale('es');
    expect(__('Welcome home'))->toBe('Bienvenido');
});

test('only owners and admins manage translations', function () {
    $this->actingAs(person(Role::Editor))->get('/admin/translations')->assertForbidden();
});

test('framework English, field names and error pages can be translated', function () {
    $strings = app(StringCatalog::class)->all();

    foreach (['Reset Password Notification', 'Regards,', 'The provided password was incorrect.', 'email', 'from address', 'This page was open for a long time. Please send it again.'] as $english) {
        expect($strings)->toHaveKey($english);
    }

    Languages::add('es');
    Translation::put('es', 'validation.required', 'Falta :attribute.', 'x');
    Translation::put('es', 'email', 'correo', 'email');
    Translation::put('es', 'from address', 'remitente', 'from address');
    Translation::put('es', 'Not Found', 'No existe', 'Not Found');
    Translation::put('es', 'Unauthenticated.', 'Sin sesión.', 'x');

    $this->withUnencryptedCookie('locale', 'es')->get('/no/such/page')->assertNotFound()->assertSee('No existe');
    app()->setLocale('es');
    $errors = validator([], ['email' => 'required', 'mail_from' => 'required'])->errors();

    expect($errors->first('email'))->toBe('Falta correo.')->and($errors->first('mail_from'))->toBe('Falta remitente.');
    $this->withCredentials()->withUnencryptedCookie('locale', 'es')->getJson('/admin')->assertJson(['message' => 'Sin sesión.']);
});

test('the setup wizard and command line wording can be translated', function () {
    $strings = app(StringCatalog::class)->all();

    foreach (['Set up your site', 'Finish setup', 'Database name', 'PHP extension: :name', 'That database already has accounts. Use an empty one.', 'No account has that email address.'] as $english) {
        expect($strings)->toHaveKey($english);
    }
});
