<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\User;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Services\Notifier;
use App\Services\Push;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

function device(string $endpoint = 'https://fcm.googleapis.com/fcm/send/abc'): array
{
    return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'key', 'auth' => 'token']];
}

/** Stands in for the push services. */
class FakePush extends Push
{
    public array $sent = [];

    public array $gone = [];

    protected function deliver(Collection $subscriptions, string $payload): array
    {
        $this->sent[] = [$subscriptions->pluck('endpoint')->all(), json_decode($payload, true)];

        return $this->gone;
    }
}

beforeEach(fn () => Setting::saveGroup('push', ['publicKey' => 'test-public', 'privateKey' => 'test-private']));

test('a signed-in person can register a device, but only with a real push service', function () {
    $this->postJson('/push-subscription', device())->assertForbidden();

    $this->actingAs($user = person(Role::Editor));
    foreach (['https://127.0.0.1/x', 'http://fcm.googleapis.com/x', 'https://fcm.googleapis.com.evil.test/x'] as $bad) {
        $this->postJson('/push-subscription', device($bad))->assertStatus(422);
    }

    $this->postJson('/push-subscription', device())->assertNoContent();
    $this->postJson('/push-subscription', device())->assertNoContent();

    expect(PushSubscription::sole()->user_id)->toBe($user->id);

    // Signing out stops notices to that device.
    auth()->logout();
    expect(PushSubscription::count())->toBe(0);
});

test('a notice goes by email and push, and dead devices are forgotten', function () {
    $this->app->instance(Push::class, $push = new FakePush);
    $this->actingAs($user = person(Role::Admin));
    $this->postJson('/push-subscription', device());
    $push->gone = [device()['endpoint']];
    Mail::fake();

    $failed = app(Notifier::class)->send([$user], 'Approval needed', 'A form is waiting.', 'https://site.test/x');

    expect($failed)->toBe([])
        ->and($push->sent[0][1])->toBe(['title' => 'Approval needed', 'body' => 'A form is waiting.', 'url' => 'https://site.test/x', 'open' => 'Open', 'icon' => App\Services\AppIcon::url('icon-192.png'), 'badge' => App\Services\AppIcon::url('badge.png')])
        ->and(PushSubscription::count())->toBe(0);
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($user->email) && $mail->heading === 'Approval needed');
});

test('the email is branded, has a button, and typed text stays text', function () {
    $mail = new SiteNotice('Approval needed', "A form from [click](https://evil.test) <b>x</b>\n\nis waiting.", 'https://site.test/x');

    $mail->assertSeeInHtml('href="https://site.test/x"', false)
        // Dark is left to the mail app: our own dark colours came out grey in Outlook.
        ->assertDontSeeInHtml('prefers-color-scheme: dark', false)
        ->assertDontSeeInHtml('All rights reserved')
        ->assertSeeInHtml('[click](https://evil.test) &lt;b&gt;x&lt;/b&gt;<br><br>is waiting.', false)
        ->assertDontSeeInHtml('href="https://evil.test"', false)
        ->assertSeeInText('https://site.test/x');
});

test('a device can be turned off by its owner only', function () {
    $this->actingAs(person(Role::Editor));
    $this->postJson('/push-subscription', device());

    $this->actingAs(person(Role::Editor))->deleteJson('/push-subscription', ['endpoint' => device()['endpoint']])->assertNoContent();
    expect(PushSubscription::count())->toBe(1);

    $this->actingAs(User::find(PushSubscription::sole()->user_id))->deleteJson('/push-subscription', ['endpoint' => device()['endpoint']]);
    expect(PushSubscription::count())->toBe(0);
});

test('a mail failure does not stop the push, and is reported back', function () {
    $this->app->instance(Push::class, $push = new FakePush);
    $this->actingAs($user = person(Role::Admin));
    $this->postJson('/push-subscription', device());
    Mail::shouldReceive('to')->andThrow(new RuntimeException('no mail server'));

    expect(app(Notifier::class)->send([$user], 'T', 'B'))->toHaveCount(1)->and($push->sent)->toHaveCount(1);
});

test('the pop-up is offered the key only when signed in, and every staff member can test', function () {
    // Nothing pops up before signing in.
    foreach (['/admin/login', '/admin/forgot-password'] as $screen) {
        $this->get($screen)->assertSee('const askHere = false', false)->assertDontSee('test-public');
    }

    $this->actingAs(person(Role::Editor))->get('/admin/settings')->assertOk()->assertSee('test-public')->assertSee('const askHere = true', false);
    Mail::fake();
    $this->post('/admin/settings/test-notification')->assertRedirect();
});
