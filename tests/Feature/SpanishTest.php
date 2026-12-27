<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\Languages;
use App\Services\StringCatalog;
use App\Services\WordingContribution;
use Illuminate\Support\Facades\Http;

test('every string has Spanish, with its placeholders', function () {
    $spanish = json_decode(file_get_contents(lang_path('es.json')), true);
    $names = fn (string $text) => collect(preg_match_all('/:[a-zA-Z_]+/', $text, $m) ? $m[0] : [])->map(fn ($n) => strtolower($n))->unique()->sort()->values()->all();

    foreach (app(StringCatalog::class)->all() as $key => $string) {
        expect($spanish)->toHaveKey($key)->and($names($spanish[$key]))->toEqual($names($string['english']), $key);
    }
});

test('a new site offers Spanish, and it shows', function () {
    expect(Languages::all())->toHaveKey('es');
    $spanish = json_decode(file_get_contents(lang_path('es.json')), true);

    $this->withUnencryptedCookie('locale', 'es')->get('/admin/login')->assertOk();
    app()->setLocale('es');
    expect(__('Save'))->toBe($spanish['Save'])->and(validator([], ['name' => 'required'])->errors()->first())->not->toContain('required');
});

test('corrected wording is sent as a pull request, by the owner only', function () {
    Translation::put('es', 'Save', 'Grabar', 'Save');
    Setting::saveGroup('github', ['token' => 'test-token']);
    // Neither a string this site added nor one that lost its placeholder is offered.
    Translation::put('en', 'Our own Sunday notice', 'Our own Sunday notice');
    Translation::put('es', 'Our own Sunday notice', 'Aviso', 'Our own Sunday notice');
    Translation::put('es', 'Delete :name?', '¿Borrar?', 'Delete :name?');
    Http::fake([
        '*/git/ref/heads/main' => Http::response(['object' => ['sha' => 'abc']]),
        '*/git/refs' => Http::response([], 201),
        '*/contents/lang/es.json*' => Http::sequence()->push(['content' => base64_encode('{"Save":"Guardar","Kept":"Sí"}'), 'sha' => 'f1'])->push([]),
        '*/pulls' => Http::response(['html_url' => 'https://github.test/pull/1'], 201),
        '*' => Http::response(['default_branch' => 'main']),
    ]);

    $this->actingAs(person(Role::Admin))->getJson('/admin/translations/fixes')->assertForbidden();
    $this->actingAs(person(Role::Owner));
    expect(app(WordingContribution::class)->changes('es'))->toHaveCount(1);
    $this->postJson('/admin/translations/fixes', ['keys' => ['Save']])->assertOk()->assertJson(['url' => 'https://github.test/pull/1']);

    Http::assertSent(fn ($request) => $request->method() === 'GET' && str_contains($request->url(), 'es.json?ref=wording-es-'));
    Http::assertSent(fn ($request) => $request->method() === 'PUT'
        && json_decode(base64_decode($request['content']), true) === ['Kept' => 'Sí', 'Save' => 'Grabar']);
});

test('a token that cannot write to the project is refused, so only a maintainer can send', function () {
    // Someone else's account; then a maintainer's token that may only read; then one that may write.
    Http::fake(['*' => Http::sequence()->push(['permissions' => ['push' => false]])
        ->push(['permissions' => ['push' => true]])->push([], 403)
        ->push(['permissions' => ['push' => true]])->push([], 422)->push([], 403)
        ->push(['permissions' => ['push' => true]])->push([], 422)->push([], 422)]);
    $this->actingAs(person(Role::Owner));

    $this->post('/admin/settings/github', ['token' => 'ghp_classic'])->assertSessionHasErrors('token');
    $this->post('/admin/settings/github', ['token' => 'github_pat_someone-elses'])->assertSessionHasErrors('token');
    $this->post('/admin/settings/github', ['token' => 'github_pat_read-only'])->assertSessionHasErrors('token');
    $this->post('/admin/settings/github', ['token' => 'github_pat_no-pull-requests'])->assertSessionHasErrors('token');
    expect(app(WordingContribution::class)->ready())->toBeFalse();
    $this->get('/admin/translations')->assertInertia(fn ($page) => $page->where('contribute', false));

    $this->post('/admin/settings/github', ['token' => 'github_pat_maintainers'])->assertSessionHasNoErrors();
    $this->get('/admin/translations')->assertInertia(fn ($page) => $page->where('contribute', true));

    $this->delete('/admin/settings/github')->assertSessionHasNoErrors();
    expect(app(WordingContribution::class)->ready())->toBeFalse();
});
