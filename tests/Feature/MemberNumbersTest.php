<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Support\MemberNumber;
use Illuminate\Support\Facades\Mail;

function numbering(array $change = []): void
{
    Setting::saveGroup('accounts', $change + [
        'registration' => 'approval',
        'questions' => [
            ['key' => 'country', 'label' => 'Country', 'type' => 'select', 'required' => true, 'options' => ['United States (US)', 'Brazil (BR)']],
            ['key' => 'state', 'label' => 'State', 'type' => 'text', 'required' => false, 'options' => []],
        ],
        'numbers' => ['on' => true, 'pattern' => '{Country}-[{State}|Country=US,CA]{number:3}', 'start' => 1, 'when' => 'approval'],
    ]);
}

function member(string $country, string $state = ''): User
{
    $user = User::factory()->create(['role' => Role::Member]);
    $user->forceFill(['answers' => [['key' => 'country', 'label' => 'Country', 'value' => $country], ['key' => 'state', 'label' => 'State', 'value' => $state]]])->save();

    return $user;
}

function numbered(string $country, string $state = ''): string
{
    MemberNumber::issue($user = member($country, $state));

    return $user->number;
}

test('each state counts on its own and other countries have no state part', function () {
    numbering();

    expect(numbered('United States (US)', 'tx'))->toBe('US-TX001')
        ->and(numbered('United States (US)', 'TX'))->toBe('US-TX002')
        ->and(numbered('United States (US)', 'Ohio (OH)'))->toBe('US-OH001')
        ->and(numbered('Brazil (BR)', 'SP'))->toBe('BR-001');
});

test('a number is never given twice, and one already taken is passed over', function () {
    numbering();
    member('Brazil (BR)')->forceFill(['number' => 'br-002'])->save();
    MemberNumber::issue($first = member('Brazil (BR)'));
    $first->delete();

    expect(numbered('Brazil (BR)'))->toBe('BR-003');
});

test('a pattern naming a question that is not asked is refused', function () {
    $this->actingAs(person(Role::Admin))->post('/admin/settings/accounts', [
        'registration' => 'open', 'questions' => [], 'numbers' => ['on' => true, 'pattern' => '{County}{number}'],
    ])->assertSessionHasErrors('numbers.pattern');
});

test('someone signs up with answers, is approved, gets a number and signs in with it', function () {
    Mail::fake();
    numbering();

    $this->post('/register', signUp(['f' => ['country' => 'United States (US)', 'state' => 'TX']]))->assertSessionHas('register_sent');
    $this->post(confirmLink(), ['password' => 'a-long-enough-one'])->assertOk();
    $sam = User::where('email', 'sam@example.test')->sole();
    expect($sam->number)->toBeNull()->and($sam->answers[1]['value'])->toBe('TX');

    $this->actingAs(person(Role::Admin))->post("/admin/users/{$sam->id}/approve");
    expect($sam->refresh()->number)->toBe('US-TX001');
    auth()->logout();

    $this->post('/admin/login', ['email' => 'us-tx001', 'password' => 'a-long-enough-one'])->assertRedirect(url('/'));
    $this->get('/blog')->assertSee('US-TX001');
});

test('a required question has to be answered', function () {
    numbering();
    $this->post('/register', signUp())->assertSessionHasErrors('f.country');
});

test('an admin saves questions and numbering', function () {
    $questions = [['key' => 'state', 'label' => 'State', 'type' => 'text', 'required' => false, 'options' => []]];

    $this->actingAs(person(Role::Admin))->post('/admin/settings/accounts', [
        'registration' => 'approval', 'notify' => [], 'emails' => '', 'questions' => $questions,
        'numbers' => ['on' => true, 'pattern' => '{State}-{number:4}', 'start' => 100, 'when' => 'signup'],
    ])->assertSessionHasNoErrors();

    expect(Setting::group('accounts')['questions'][0]['label'])->toBe('State')
        ->and(numbered('x', 'tx'))->toBe('TX-0100');
});
