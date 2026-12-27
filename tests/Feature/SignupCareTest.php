<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Duplicates;
use App\Support\SignupMessages;
use Illuminate\Support\Facades\Mail;

test('a likely duplicate is pointed out to whoever approves', function () {
    $first = person(Role::Member);
    $first->forceFill(['name' => 'Ann Lee', 'email' => 'ann.lee@gmail.com'])->save();
    $again = person(Role::Member);
    $again->forceFill(['name' => 'LEE, Ann', 'email' => 'annlee+2@googlemail.com', 'pending' => 'approval'])->save();
    $other = person(Role::Member);
    $other->forceFill(['name' => 'Bob Ray', 'answers' => [['key' => 'born', 'label' => 'Born', 'value' => '12-05-1990']]])->save();
    $sameDay = person(Role::Member);
    $sameDay->forceFill(['name' => 'Cy Moe', 'answers' => [['key' => 'born', 'label' => 'Born', 'value' => '12-05-1990']]])->save();

    expect((new Duplicates)->of($again)->pluck('id')->all())->toBe([$first->id])
        ->and((new Duplicates)->of($other))->toBeEmpty();
});

test('declining tells them why, in the site\'s own words, and removes the account', function () {
    Mail::fake();
    Setting::saveGroup('accounts', ['registration' => 'approval', 'messages' => ['declined' => 'Sorry :name, :site is for members only.']]);
    $user = person(Role::Member);
    $user->forceFill(['name' => 'Ann', 'pending' => 'approval'])->save();

    $this->actingAs(person(Role::Editor))->post("/admin/users/{$user->id}/decline")->assertForbidden();
    $this->actingAs(person(Role::Admin))->post("/admin/users/{$user->id}/decline", ['reason' => 'Ask your leader.'])->assertSessionHasNoErrors();

    expect(User::find($user->id))->toBeNull();
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => str_contains($mail->body, 'Sorry Ann, '.config('app.name').' is for members only.') && str_contains($mail->body, 'Ask your leader.'));
});

test('an empty message keeps ours, and the site\'s own is used when written', function () {
    expect(SignupMessages::get('ready'))->toBe('Your account is ready.');
    Setting::saveGroup('accounts', ['messages' => ['ready' => 'Welcome to :site!']]);
    expect(SignupMessages::get('ready'))->toBe('Welcome to '.config('app.name').'!');
});

test('telephone answers and names in other scripts are matched', function () {
    Setting::saveGroup('accounts', ['questions' => [['key' => 'cell', 'label' => 'Phone', 'type' => 'tel', 'required' => false, 'options' => []]]]);
    $first = person(Role::Member);
    $first->forceFill(['name' => '王 小明', 'answers' => [['key' => 'cell', 'label' => 'Phone', 'value' => '(555) 010-2030']]])->save();
    $again = person(Role::Member);
    $again->forceFill(['name' => '小明 王'])->save();
    $called = person(Role::Member);
    $called->forceFill(['name' => 'Someone Else', 'answers' => [['key' => 'cell', 'label' => 'Phone', 'value' => '+1 555 010 2030']]])->save();

    expect((new Duplicates)->of($again)->pluck('id')->all())->toBe([$first->id])
        ->and((new Duplicates)->of($called)->pluck('id')->all())->toBe([$first->id]);
});
