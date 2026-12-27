<?php

use App\Enums\Role;
use App\Models\Announcement;
use App\Models\Form;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Setting;
use App\Models\Translation;
use App\Mail\SiteNotice;
use App\Services\FormActions;
use App\Services\StringCatalog;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Http;

test('a page is read in the visitor\'s language, and what is not translated stays as written', function () {
    $this->actingAs(person(Role::Admin));
    $this->post('/admin/pages', ['title' => 'About us', 'slug' => 'about', 'body' => '<p>We help.</p>', 'published' => true,
        'translations' => ['es' => ['title' => 'Quiénes somos', 'body' => '']]])->assertSessionHasNoErrors();
    MenuItem::create(['location' => 'header', 'page_id' => Page::first()->id, 'position' => 0, 'audience' => 'all']);
    auth()->logout();

    $this->get('/about')->assertSee('About us')->assertDontSee('Quiénes somos');
    $this->withUnencryptedCookie('locale', 'es')->get('/about')->assertSee('Quiénes somos')->assertSee('We help.')->assertDontSee('About us');
});

test('a translation is shown to be behind once the original changes', function () {
    $this->actingAs(person(Role::Admin));
    $page = ['title' => 'News', 'slug' => 'news', 'body' => '<p>One</p>', 'translations' => ['es' => ['title' => 'Noticias']]];
    $this->post('/admin/pages', $page);
    $id = Page::first()->id;
    $behind = fn () => $this->get("/admin/pages/$id/edit")->assertInertia(fn ($screen) => $screen->where('behind', []));
    $behind();

    $this->put("/admin/pages/$id", ['body' => '<p>Two</p>'] + $page);
    $this->get("/admin/pages/$id/edit")->assertInertia(fn ($screen) => $screen->where('behind', ['es']));

    $this->put("/admin/pages/$id", ['body' => '<p>Two</p>', 'translations' => ['es' => ['title' => 'Noticias', 'current' => true]]] + $page);
    $behind();
});

test('menu links, announcements and form questions are listed for translating and shown translated', function () {
    MenuItem::create(['location' => 'header', 'label' => 'Give now', 'url' => 'https://example.org', 'position' => 0, 'audience' => 'all']);
    Announcement::create(['name' => 'n', 'message' => 'Meeting tonight', 'place' => 'strip', 'color' => 'amber', 'audience' => 'all', 'active' => true]);
    Form::create(['name' => 'Contact', 'slug' => 'contact', 'open' => true, 'notify' => [], 'fields' => [
        ['key' => 'about', 'label' => 'What about', 'type' => 'select', 'required' => true, 'options' => ['Prayer']],
    ]]);
    Setting::saveGroup('accounts', ['questions' => [['key' => 'city', 'label' => 'Your city', 'type' => 'text', 'required' => false, 'options' => []]]]);

    $strings = app(StringCatalog::class)->all();

    foreach (['Give now', 'Meeting tonight', 'What about', 'Prayer', 'Your city', 'Contact'] as $text) {
        expect($strings[$text]['source'] ?? null)->toBe('content');
    }

    foreach (['Give now' => 'Da ahora', 'Meeting tonight' => 'Reunión esta noche', 'What about' => 'Sobre qué', 'Prayer' => 'Oración'] as $english => $spanish) {
        Translation::put('es', $english, $spanish, $english);
    }

    $this->withUnencryptedCookie('locale', 'es')->get('/form/contact')->assertSee('Da ahora')->assertSee('Reunión esta noche')->assertSee('Sobre qué')
        // The answer kept is the site's own wording; only what is read changes.
        ->assertSee('<option value="Prayer" >Oración</option>', false);
});

test('the original can be machine translated, and translations travel to a connected site', function () {
    Setting::saveGroup('translator', ['key' => 'k']);
    Http::fake(['openrouter.ai/*' => Http::response(['choices' => [['message' => ['content' => '{"0":"Hola","1":"<p>Mundo</p>"}']]]])]);
    $this->actingAs(person(Role::Admin))->postJson('/admin/pages/translate', ['locale' => 'es', 'title' => 'Hello', 'body' => '<p>World</p>'])
        ->assertOk()->assertExactJson(['title' => 'Hola', 'body' => '<p>Mundo</p>']);

    siteNamed('caller')->update(['may_send_content' => true]);
    $this->withToken('caller')->postJson('/api/content', ['kind' => 'page', 'id' => 3, 'title' => 'Hello', 'slug' => 'hello', 'body' => '<p>World</p>',
        'translations' => ['es' => ['title' => 'Hola', 'mark' => 'theirs'], 'xx' => ['title' => 'no']]])->assertOk();
    $copy = Page::sole();
    expect($copy->translations)->toBe(['es' => ['title' => 'Hola', 'mark' => $copy->wordsMark()]]);
});

test('an older site sending again keeps the translations added here', function () {
    siteNamed('caller')->update(['may_send_content' => true]);
    $send = fn (array $more) => $this->withToken('caller')->postJson('/api/content', $more + ['kind' => 'page', 'id' => 3, 'title' => 'Hello', 'slug' => 'hello'])->assertOk();
    $send(['translations' => ['es' => ['title' => 'Hola', 'behind' => true]]]);
    expect(Page::sole()->translations['es']['mark'])->toBeNull();

    $send([]);
    expect(Page::sole()->translations['es']['title'])->toBe('Hola');
});

test('the automatic reply is in the language the visitor was reading', function () {
    Mail::fake();
    $form = Form::create(['name' => 'Contact', 'slug' => 'contact', 'open' => true, 'notify' => [], 'fields' => [['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'options' => []]],
        'automations' => ['reply' => ['field' => 'email', 'subject' => 'Thanks for writing', 'message' => 'We will answer.']]]);
    Translation::put('es', 'Thanks for writing', 'Gracias por escribir', 'Thanks for writing');
    $entry = $form->entries()->create(['answers' => [['key' => 'email', 'label' => 'Email', 'value' => 'a@example.test']]]);

    app()->setLocale('es');
    FormActions::after($form, $entry);
    app(DeferredCallbackCollection::class)->invoke();

    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->heading === 'Gracias por escribir');
});

test('a members page sent from another site arrives for members only, and is never loosened', function () {
    siteNamed('caller')->update(['may_send_content' => true]);
    $send = fn (array $more) => $this->withToken('caller')->postJson('/api/content', $more + ['kind' => 'page', 'id' => 4, 'title' => 'Room', 'slug' => 'room'])->assertOk();
    $send(['members' => true]);
    expect(Page::sole()->audience)->toBe('members');

    $send(['members' => false]);
    expect(Page::sole()->audience)->toBe('members');
});
