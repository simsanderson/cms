<?php

use App\Enums\Role;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\Page;
use App\Mail\SiteNotice;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;

function contactForm(array $notify = []): Form
{
    return Form::create(['name' => 'Contact', 'slug' => 'contact', 'open' => true, 'notify' => $notify, 'fields' => [
        ['key' => 'name', 'label' => 'Your name', 'type' => 'text', 'required' => true, 'options' => []],
        ['key' => 'topic', 'label' => 'Topic', 'type' => 'select', 'required' => false, 'options' => ['Visit', 'Prayer']],
    ]]);
}

/** What a browser sends from a form shown ten seconds ago. */
function sending(array $answers, array $extra = []): array
{
    return ['_form' => 'contact', 'hp_at' => Crypt::encryptString((string) (now()->timestamp - 10)), 'f' => $answers] + $extra;
}

test('an editor builds a form, and it shows on the page that names it', function () {
    $this->actingAs(person(Role::Editor));

    $this->post('/admin/forms', ['name' => 'Visit', 'slug' => 'visit', 'notify' => [], 'open' => true, 'fields' => [
        ['key' => 'day', 'label' => 'Which day', 'type' => 'select', 'required' => true, 'options' => ['Sunday', ' ', 'Friday']],
    ]])->assertSessionHasNoErrors();
    expect(Form::sole()->fields[0]['options'])->toBe(['Sunday', 'Friday']);

    $this->post('/admin/forms', ['name' => 'Empty', 'slug' => 'empty', 'notify' => [], 'fields' => [['key' => 'a', 'label' => 'Pick', 'type' => 'select', 'options' => []]]])
        ->assertSessionHasErrors('fields');

    Page::create(['title' => 'Come', 'slug' => 'come', 'body' => '<p>Hello</p><p>[form:visit]</p><p>[form:gone]</p>', 'published' => true]);
    $this->get('/come')->assertOk()->assertSee('Which day')->assertSee('action="'.url('/form/visit').'"', false)->assertDontSee('[form:', false);
});

test('a visitor sends it, it is kept, and the people chosen are told', function () {
    Mail::fake();
    $editor = person(Role::Editor);
    $member = person(Role::Member);
    $form = contactForm([$editor->id, $member->id]);

    $this->post('/form/contact', sending(['name' => 'Pat', 'topic' => 'Visit']))->assertSessionHasNoErrors()->assertSessionHas('form_sent', 'contact');

    expect(FormEntry::sole()->answers)->toBe([['key' => 'name', 'label' => 'Your name', 'value' => 'Pat'], ['key' => 'topic', 'label' => 'Topic', 'value' => 'Visit']]);
    Mail::assertSent(SiteNotice::class, 1);
    Mail::assertSent(SiteNotice::class, fn (SiteNotice $mail) => $mail->hasTo($editor->email) && str_contains($mail->body, 'Your name: Pat'));
});

test('robots, hurried sends and made-up answers are not kept', function () {
    contactForm();

    // The hidden box filled: told it worked, nothing kept.
    $this->post('/form/contact', sending(['name' => 'Bot'], ['hp_web' => 'http://spam.example']))->assertSessionHas('form_sent');
    $this->post('/form/contact', ['hp_at' => Crypt::encryptString((string) now()->timestamp), 'f' => ['name' => 'Fast']])->assertSessionHasErrors('form');
    $this->post('/form/contact', sending(['name' => '', 'topic' => 'Money']))->assertSessionHasErrors(['f.name', 'f.topic']);
    expect(FormEntry::count())->toBe(0);

    $this->post('/form/contact', sending(['name' => 'A']));
    $this->post('/form/contact', sending(['name' => 'B']));
    $this->post('/form/contact', sending(['name' => 'C']))->assertTooManyRequests();
});

test('a closed form takes nothing', function () {
    contactForm()->update(['open' => false]);

    $this->get('/form/contact')->assertNotFound();
    $this->post('/form/contact', sending(['name' => 'Pat']))->assertNotFound();
});

test('entries are read, downloaded safely and deleted by those who edit content', function () {
    $form = contactForm();
    $entry = $form->entries()->create(['answers' => [['label' => 'Your name', 'value' => '=HYPERLINK("x")']]]);

    $this->actingAs(person(Role::Member))->get("/admin/forms/{$form->id}/entries")->assertForbidden();
    $this->actingAs(person(Role::Editor));
    $this->get("/admin/forms/{$form->id}/entries")->assertInertia(fn ($page) => $page->where('entries.0.unread', true));
    expect($entry->refresh()->read_at)->not->toBeNull();

    expect($this->get("/admin/forms/{$form->id}/export")->assertOk()->streamedContent())->toContain("'=HYPERLINK");

    $this->delete("/admin/forms/{$form->id}/entries/{$entry->id}");
    expect(FormEntry::count())->toBe(0);
});
