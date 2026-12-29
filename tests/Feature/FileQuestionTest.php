<?php

use App\Enums\Role;
use App\Models\Form;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

function statementForm(): Form
{
    return Form::create(['name' => 'Apply', 'slug' => 'apply', 'open' => true, 'notify' => [], 'fields' => [
        ['key' => 'statement', 'label' => 'Statement', 'type' => 'file', 'required' => true, 'options' => []],
    ]]);
}

function sentAt(): string
{
    return Crypt::encryptString((string) (now()->timestamp - 10));
}

beforeEach(fn () => Storage::fake('local'));

test('a file sent with a form is kept privately and only staff can fetch it', function () {
    $form = statementForm();

    $this->get('/form/apply')->assertSee('multipart/form-data', false)->assertSee('type="file"', false);
    $this->post('/form/apply', ['hp_at' => sentAt(), 'f' => ['statement' => UploadedFile::fake()->create('../Our beliefs.pdf', 20, 'application/pdf')]])->assertSessionHas('form_sent');

    $entry = $form->entries()->sole();
    $answer = $entry->answers[0];
    expect($answer['value'])->toBe('Our beliefs.pdf');
    Storage::disk('local')->assertExists($answer['file']);
    $url = "/admin/forms/{$form->id}/entries/{$entry->id}/files/statement";

    $this->get($url)->assertRedirect();
    $this->actingAs(person(Role::Member))->get($url)->assertForbidden();

    $owner = person(Role::Owner, twoStep: true);
    $this->actingAs($owner)->get($url)->assertOk()->assertDownload('Our beliefs.pdf');
    // Where it is kept is not told to the browser.
    $this->get("/admin/forms/{$form->id}/entries")->assertDontSee($answer['file'], false);

    $this->delete("/admin/forms/{$form->id}/entries/{$entry->id}");
    Storage::disk('local')->assertMissing($answer['file']);
});

test('only documents and pictures are taken', function (string $name, int $kilobytes, string $mime) {
    $form = statementForm();

    $this->post('/form/apply', ['hp_at' => sentAt(), 'f' => ['statement' => UploadedFile::fake()->create($name, $kilobytes, $mime)]])->assertSessionHasErrors('f.statement');

    expect($form->entries()->count())->toBe(0)->and(Storage::disk('local')->allFiles())->toBe([]);
})->with([
    'a script' => ['shell.php', 2, 'application/x-php'],
    'a web page' => ['page.html', 2, 'text/html'],
    'a script called a document' => ['shell.pdf', 2, 'application/x-php'],
    'too big' => ['big.pdf', 10241, 'application/pdf'],
]);

test('deleting a form takes its files', function () {
    $form = statementForm();
    $this->post('/form/apply', ['hp_at' => sentAt(), 'f' => ['statement' => UploadedFile::fake()->create('a.pdf', 5, 'application/pdf')]]);

    $form->delete();

    expect(Storage::disk('local')->allFiles())->toBe([]);
});

test('a file sent at sign-up stays with the account until it goes', function () {
    Mail::fake();
    Setting::saveGroup('accounts', ['registration' => 'approval', 'questions' => [['key' => 'statement', 'label' => 'Statement', 'type' => 'file', 'required' => false, 'options' => []]]]);

    $this->post('/register', ['hp_at' => sentAt(), 'name' => 'Sam', 'email' => 'sam@example.com', 'password' => 'a long enough password', 'password_confirmation' => 'a long enough password',
        'f' => ['statement' => UploadedFile::fake()->create('beliefs.pdf', 5, 'application/pdf')]])->assertSessionHas('register_sent');

    $user = User::where('email', 'sam@example.com')->sole();
    $path = $user->answers[0]['file'];
    Storage::disk('local')->assertExists($path);
    $this->actingAs(person(Role::Owner, twoStep: true))->get("/admin/users/{$user->id}/files/statement")->assertDownload('beliefs.pdf');

    $user->delete();
    Storage::disk('local')->assertMissing($path);
});
