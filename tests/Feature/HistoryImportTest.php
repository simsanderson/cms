<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Form;
use App\Models\Setting;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

test('past entries and notes come over once, quietly', function () {
    Mail::fake();
    Storage::fake('local');
    Setting::saveGroup('copy', ['on' => true]);
    $folder = sys_get_temp_dir().'/history-'.uniqid();
    mkdir($folder);
    $contact = Form::create(['name' => 'Contact', 'slug' => 'contact', 'fields' => [], 'notify' => ['office@example.com']]);
    $student = person(Role::Member);
    $course = Course::create(['title' => 'Grief & Loss', 'slug' => 'grief', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'First', 'position' => 1]);

    file_put_contents("$folder/a.pdf", 'paper');
    file_put_contents("$folder/b.pdf", 'second');
    file_put_contents("$folder/form-1.csv", "\u{FEFF}\"Name\",\"Paper\",\"Entry Id\",\"Entry Date\",\"User IP\"\n\"Pat\",\"https://old.example/up/My%20paper.pdf, https://old.example/up/two.pdf\",\"4\",\"2024-03-01 09:00:00\",\"10.0.0.1\"\n");
    file_put_contents("$folder/form-2.csv", "Question,Entry Date\nWhy,2023-01-01 10:00:00\n");
    file_put_contents("$folder/notes.json", json_encode([
        ['email' => strtoupper($student->email), 'course' => 'Grief &amp; Loss', 'lesson' => 'first', 'body' => '<p>Later</p>', 'date' => '2024-02-02 10:00:00'],
        ['email' => $student->email, 'course' => 'Grief & Loss', 'lesson' => 'First', 'body' => 'Sooner', 'date' => '2024-01-01 10:00:00'],
        ['email' => 'gone@example.com', 'course' => 'Grief & Loss', 'lesson' => 'First', 'body' => 'x', 'date' => '2024-01-01 10:00:00'],
    ]));
    file_put_contents("$folder/plan.json", json_encode([
        'timezone' => 'America/Chicago', 'notes' => 'notes.json', 'files' => ['https://old.example/up/My%20paper.pdf' => 'a.pdf', 'https://old.example/up/two.pdf' => 'b.pdf'],
        'forms' => [['csv' => 'form-1.csv', 'title' => 'Contact', 'to' => 'contact'], ['csv' => 'form-2.csv', 'title' => 'Camp meeting']],
    ]));

    $this->artisan('cms:import-history', ['folder' => $folder])->assertSuccessful();
    $this->artisan('cms:import-history', ['folder' => $folder])->assertSuccessful();

    $entry = $contact->entries()->sole();
    expect(array_column($entry->answers, 'label'))->toBe(['Name', 'Paper', 'Paper'])
        ->and($entry->answers[1]['value'])->toBe('My paper.pdf')
        ->and(Storage::disk('local')->get($entry->answers[1]['file']))->toBe('paper')
        ->and(Storage::disk('local')->get($entry->answers[2]['file']))->toBe('second')
        ->and($entry->created_at->utc()->format('Y-m-d H:i'))->toBe('2024-03-01 15:00')
        ->and($entry->read_at)->not->toBeNull();

    $old = Form::where('slug', 'old-camp-meeting')->sole();
    expect($old->open)->toBeFalse()->and($old->entries()->count())->toBe(1);
    expect(DB::table('lesson_notes')->where('lesson_id', $lesson->id)->where('user_id', $student->id)->value('body'))->toBe("Sooner\n\nLater");
    Mail::assertNothingSent();

    // The list and the closed form still open for staff.
    $this->actingAs(person(Role::Admin))->get("/admin/forms/{$old->id}/entries")->assertOk();
    $this->get("/admin/forms/{$old->id}/edit")->assertOk();
    $this->get('/admin/forms')->assertOk();
});
