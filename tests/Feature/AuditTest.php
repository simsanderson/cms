<?php

use App\Enums\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Push;
use App\Support\MemberNumber;
use App\Support\Search;

test('a member number can never lose its count or an answer it needs', function () {
    $questions = [['key' => 'country', 'label' => 'Country', 'type' => 'text', 'required' => false, 'options' => []]];
    expect(MemberNumber::problem('X[-{number}|Country=US]', $questions))->not->toBeNull()
        ->and(MemberNumber::problem('{Country}-{number:3}', $questions))->toBeNull();

    Setting::saveGroup('accounts', ['questions' => $questions, 'numbers' => ['on' => true, 'pattern' => '{Country}-{number:3}']]);
    expect(MemberNumber::asking($questions)[0]['required'])->toBeTrue();

    $user = User::factory()->create(['answers' => [['key' => 'country', 'label' => 'Country', 'value' => '']]]);
    MemberNumber::issue($user);
    expect($user->fresh()->number)->toBeNull();

    // A pattern saved before it was refused gives no number instead of looping.
    Setting::saveGroup('accounts', ['numbers' => ['on' => true, 'pattern' => 'X[{number}|Country=US]']]);
    MemberNumber::issue($user);
    expect(MemberNumber::preview($user))->toBeNull()->and($user->fresh()->number)->toBeNull();
});

test('search takes what was typed literally', function () {
    User::factory()->create(['name' => 'john_doe!']);
    User::factory()->create(['name' => 'johnxdoe']);
    $found = fn (string $term) => User::where(fn ($query) => Search::orContains($query, 'name', $term))->pluck('name')->all();

    expect($found('john_doe!'))->toBe(['john_doe!'])->and($found('%'))->toBe([]);
});

test('a person who has lost access does not stop account settings being saved', function () {
    $gone = User::factory()->create(['role' => Role::Member]);
    Setting::saveGroup('accounts', ['notify' => [$gone->id, 999]]);
    $this->actingAs(person(Role::Owner));

    $this->get('/admin/settings')->assertInertia(fn ($page) => $page->where('accounts.notify', []));
});

test('a long notice is cut small enough to be pushed', function () {
    $cut = new ReflectionMethod(Push::class, 'cut');

    expect(strlen($cut->invoke(null, str_repeat('é', 5000), 1500)))->toBeLessThanOrEqual(1503)
        ->and($cut->invoke(null, 'short', 1500))->toBe('short');
});
