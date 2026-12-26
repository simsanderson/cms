<?php

use App\Enums\Role;
use App\Filament\Pages\Notifications;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Services\Notifier;
use App\Services\Push;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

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
    $sent = [];
    Mail::shouldReceive('raw')->once()->andReturnUsing(function ($body) use (&$sent) { $sent[] = $body; });

    $failed = app(Notifier::class)->send([$user], 'Approval needed', 'A form is waiting.', 'https://site.test/x');

    expect($failed)->toBe([])
        ->and($sent)->toBe(["A form is waiting.\n\nhttps://site.test/x"])
        ->and($push->sent[0][1])->toBe(['title' => 'Approval needed', 'body' => 'A form is waiting.', 'url' => 'https://site.test/x'])
        ->and(PushSubscription::count())->toBe(0);
});

test('a mail failure does not stop the push, and is reported back', function () {
    $this->app->instance(Push::class, $push = new FakePush);
    $this->actingAs($user = person(Role::Admin));
    $this->postJson('/push-subscription', device());
    Mail::shouldReceive('raw')->andThrow(new RuntimeException('no mail server'));

    expect(app(Notifier::class)->send([$user], 'T', 'B'))->toHaveCount(1)->and($push->sent)->toHaveCount(1);
});

test('the pop-up is offered the key only when signed in, and every staff member can test', function () {
    // Nothing pops up before signing in.
    foreach (['/admin/login', '/admin/password-reset/request'] as $screen) {
        $this->get($screen)->assertSee('const askHere = false', false)->assertDontSee('test-public');
    }

    $this->actingAs(person(Role::Editor))->get(Notifications::getUrl())->assertOk()->assertSee('test-public')->assertSee('const askHere = true', false);
    Mail::shouldReceive('raw')->once();
    Livewire::test(Notifications::class)->callAction('test')->assertOk();
});
