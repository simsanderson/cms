<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\Setting;
use Illuminate\Http\Client\Request as Sent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function formBody(array $change = []): array
{
    return $change + ['name' => 'Camp', 'slug' => 'camp', 'notify' => [], 'open' => true, 'fields' => [
        ['key' => 'mail', 'label' => 'Email', 'type' => 'email', 'required' => true, 'options' => []],
        ['key' => 'age', 'label' => 'Age group', 'type' => 'select', 'required' => false, 'options' => ['Child', 'Adult']],
    ]];
}

function camp(array $change = []): Form
{
    return Form::create($change + formBody(['slug' => 'contact']));
}

test('the sender is answered, an answer picks who else hears, and the entry is passed on', function () {
    Mail::fake();
    Http::fake();
    $youth = person(Role::Editor);
    camp(['automations' => [
        'reply' => ['field' => 'mail', 'subject' => 'We have it', 'message' => 'Thank you'],
        'routes' => [['field' => 'age', 'value' => 'Child', 'user' => $youth->id]],
        'webhook' => ['url' => 'https://93.184.216.34/hook', 'secret' => 'shared-secret'],
    ]]);

    $this->post('/form/contact', sending(['mail' => 'parent@example.test', 'age' => 'Child']))->assertSessionHasNoErrors();

    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('parent@example.test') && $mail->heading === 'We have it' && ! str_contains($mail->body, 'Child'));
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($youth->email));
    Http::assertSent(fn (Sent $call) => $call->url() === 'https://93.184.216.34/hook'
        && $call->header('X-Form-Signature')[0] === 'sha256='.hash_hmac('sha256', $call->body(), 'shared-secret'));
});

test('only those who manage people set where entries go, and never to an inside address', function () {
    $this->actingAs(person(Role::Admin));
    foreach (['https://127.0.0.1/x', 'https://10.0.0.5/x', 'https://169.254.169.254/x', 'http://93.184.216.34/x'] as $url) {
        $this->post('/admin/forms', formBody(['webhook' => $url]))->assertSessionHasErrors('webhook');
    }
    $this->post('/admin/forms', formBody(['webhook' => 'https://93.184.216.34/hook']))->assertSessionHasNoErrors();

    $form = Form::sole();
    $this->actingAs(person(Role::Editor))->put("/admin/forms/{$form->id}", formBody(['webhook' => 'https://93.184.216.35/elsewhere']))->assertSessionHasNoErrors();
    expect($form->refresh()->automations['webhook']['url'])->toBe('https://93.184.216.34/hook');
});

function payingForm(): Form
{
    Setting::saveGroup('paypal', ['client_id' => 'test-id', 'secret' => 'test-secret', 'mode' => 'sandbox']);

    return camp(['payment' => ['type' => 'choose', 'amount' => '5.00', 'currency' => 'USD', 'description' => 'Camp fee']]);
}

function fakePayPal(string $status = 'COMPLETED', string $value = '25.00'): void
{
    Http::fake([
        '*/v1/oauth2/token' => Http::response(['access_token' => 't', 'expires_in' => 300]),
        '*/v2/checkout/orders/ORDER1/capture' => Http::response(['purchase_units' => [['payments' => ['captures' => [
            ['id' => 'CAP1', 'status' => $status, 'amount' => ['currency_code' => 'USD', 'value' => $value]],
        ]]]]]),
        '*/v2/checkout/orders' => Http::response(['id' => 'ORDER1', 'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDER1']]]),
    ]);
}

test('a payment goes to PayPal and counts only once the money is taken', function () {
    Mail::fake();
    fakePayPal();
    $editor = person(Role::Editor);
    payingForm()->update(['notify' => [$editor->id]]);

    $this->post('/form/contact', sending(['mail' => 'a@example.test'], ['amount' => '2']))->assertSessionHasErrors('amount');
    $this->post('/form/contact', sending(['mail' => 'a@example.test'], ['amount' => '25']))->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDER1');

    expect(FormEntry::sole()->payment['status'])->toBe('unpaid');
    Mail::assertNothingSent();
    Http::assertSent(fn (Sent $call) => str_ends_with($call->url(), '/v2/checkout/orders') && $call['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => '25.00']);

    $this->get('/form/contact/paid?token=ORDER1')->assertRedirect('/form/contact')->assertSessionHas('form_sent');
    $this->get('/form/contact/paid?token=ORDER1')->assertSessionHas('form_sent');

    expect(FormEntry::sole()->payment['status'])->toBe('paid');
    Mail::assertSent(SiteNotice::class, 1);
    Http::assertSentCount(3); // the token, the order, and one capture
    $this->get('/form/contact/paid?token=UNKNOWN')->assertNotFound();
});

test('a wrong amount or a refused payment is not marked paid', function (string $status, string $value) {
    Mail::fake();
    fakePayPal($status, $value);
    payingForm();

    $this->post('/form/contact', sending(['mail' => 'a@example.test'], ['amount' => '25']));
    $this->get('/form/contact/paid?token=ORDER1')->assertSessionHasErrors('form');

    expect(FormEntry::sole()->payment['status'])->toBe('unpaid');
    Mail::assertNothingSent();
})->with([['COMPLETED', '1.00'], ['DECLINED', '25.00']]);

test('the PayPal secret is kept encrypted and never sent to the screen', function () {
    $this->actingAs(person(Role::Owner))->post('/admin/settings/paypal', ['client_id' => 'id', 'secret' => 'not-a-real-secret', 'mode' => 'sandbox']);

    expect(Setting::find('paypal')->value)->not->toContain('not-a-real-secret');
    $this->get('/admin/settings?tab=payments')->assertDontSee('not-a-real-secret')->assertInertia(fn ($page) => $page->where('paypal.saved', true));
    $this->actingAs(person(Role::Admin))->post('/admin/settings/paypal', ['client_id' => 'x', 'mode' => 'live'])->assertForbidden();
});

test('a rule can watch any question and tell an address without an account', function () {
    Mail::fake();
    camp(['automations' => ['routes' => [
        ['field' => 'mail', 'match' => 'contains', 'value' => '@EXAMPLE.test', 'user' => null, 'email' => 'county@example.test'],
        ['field' => 'age', 'match' => 'is', 'value' => 'Adult', 'user' => null, 'email' => 'adults@example.test'],
    ]]]);

    $this->post('/form/contact', sending(['mail' => 'parent@example.test', 'age' => 'Child']))->assertSessionHasNoErrors();

    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('county@example.test'));
    Mail::assertNotSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('adults@example.test'));
});

test('a rule needs a person or a good address', function () {
    $this->actingAs(person(Role::Admin));
    $this->post('/admin/forms', formBody(['routes' => [['field' => 'x', 'value' => 'y', 'user' => null, 'email' => 'nonsense']]]))
        ->assertSessionHasErrors('routes.0.email');
    $this->post('/admin/forms', formBody(['routes' => [['field' => 'x', 'value' => 'y', 'user' => null, 'email' => null]]]))
        ->assertSessionHasErrors('routes.0.email');
});

test('a members only form asks them to sign in, keeps a draft and writes to a second address', function () {
    Mail::fake();
    camp(['members' => true, 'drafts' => true, 'fields' => [
        ['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'options' => []],
        ['key' => 'pastor', 'label' => 'Pastor email', 'type' => 'email', 'required' => true, 'options' => []],
    ], 'automations' => ['second' => ['field' => 'pastor', 'subject' => 'About {name}', 'message' => '{name} asked. {pastor}']]]);

    $this->get('/form/contact')->assertSee('Please sign in')->assertDontSee('name="f[name]"', false);
    $this->post('/form/contact', sending(['name' => 'Sam', 'pastor' => 'p@example.test']))->assertRedirect('/login');
    expect(FormEntry::count())->toBe(0);

    $this->actingAs(person(Role::Member));
    $this->post('/form/contact', ['save_draft' => '1', 'f' => ['name' => 'Half done']]);
    $this->get('/form/contact')->assertSee('value="Half done"', false);
    expect(FormEntry::count())->toBe(0);

    $this->post('/form/contact', sending(['name' => 'Sam see http://bad.example', 'pastor' => 'p@example.test']))->assertSessionHasNoErrors();
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo('p@example.test') && str_contains($mail->heading, 'Sam') && ! str_contains($mail->body, '://') && str_contains($mail->body, '{pastor}'));
    $this->get('/form/contact')->assertDontSee('Half done');
});
