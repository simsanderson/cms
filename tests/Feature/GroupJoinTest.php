<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Form;
use App\Models\Group;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

function volunteerForm(Group $group): Form
{
    return Form::create(['name' => 'Volunteer', 'slug' => 'volunteer', 'open' => true, 'notify' => [],
        'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true, 'options' => []], ['key' => 'email', 'label' => 'Email', 'type' => 'email', 'required' => true, 'options' => []]],
        'automations' => ['group' => ['id' => $group->id, 'field' => 'email']]]);
}

function entry(Form $form, string $email)
{
    return $form->entries()->create(['answers' => [['key' => 'name', 'label' => 'Name', 'value' => 'Ann'], ['key' => 'email', 'label' => 'Email', 'value' => $email]]]);
}

test('a sender with no account is invited once approved, and makes it with their own password', function () {
    Mail::fake();
    $group = Group::create(['name' => 'Volunteers']);
    $form = volunteerForm($group);
    $sent = entry($form, 'Ann@Example.test');
    expect(User::count())->toBe(0);

    $this->actingAs(person(Role::Admin))->post("/admin/forms/{$form->id}/entries/{$sent->id}/join")->assertSessionHasNoErrors();
    $ann = User::where('email', 'ann@example.test')->sole();
    expect($ann->pending)->toBe('invite')->and($ann->role)->toBe(Role::Member)->and($group->users()->pluck('users.id')->all())->toBe([$ann->id]);

    $link = null;
    Mail::assertSent(SiteNotice::class, function (SiteNotice $mail) use (&$link) {
        return (bool) ($link = $mail->url);
    });
    auth()->logout();
    $this->get($link)->assertOk()->assertSee('ann@example.test');
    $this->post($link, ['name' => 'Ann', 'password' => 'a-long-password-1', 'password_confirmation' => 'a-long-password-1'])->assertRedirect('/admin/login');
    expect($ann->fresh()->pending)->toBeNull();
    // Used once.
    $this->get($link)->assertStatus(410);
});

test('someone who already has an account is added, and only those who manage people may do it', function () {
    Mail::fake();
    $group = Group::create(['name' => 'Volunteers']);
    $form = volunteerForm($group);
    $member = person(Role::Member);
    $sent = entry($form, $member->email);

    $this->actingAs(person(Role::Editor))->post("/admin/forms/{$form->id}/entries/{$sent->id}/join")->assertForbidden();
    $this->actingAs(person(Role::Admin))->post("/admin/forms/{$form->id}/entries/{$sent->id}/join")->assertSessionHasNoErrors();
    expect($group->users()->pluck('users.id')->all())->toBe([$member->id])->and($member->fresh()->pending)->toBeNull();
    $this->get("/admin/forms/{$form->id}/entries")->assertInertia(fn ($screen) => $screen->where('entries.0.standing', 'in'));
});

test('correcting a mistyped address ends the invitation sent to it', function () {
    Mail::fake();
    $form = volunteerForm(Group::create(['name' => 'Volunteers']));
    $sent = entry($form, 'wrong@example.test');
    $this->actingAs(person(Role::Admin))->post("/admin/forms/{$form->id}/entries/{$sent->id}/join");

    $link = null;
    Mail::assertSent(SiteNotice::class, function (SiteNotice $mail) use (&$link) {
        return (bool) ($link = $mail->url);
    });
    User::where('email', 'wrong@example.test')->sole()->forceFill(['email' => 'right@example.test'])->save();
    auth()->logout();

    $this->get($link)->assertStatus(410);
});
