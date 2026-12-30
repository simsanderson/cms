<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\CourseQuestion;
use App\Services\QuestionImport;
use App\Services\WordPressImport;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

test('a student asks, staff answer, and only the asker and staff see it', function () {
    Mail::fake();
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1, 'published' => true]);
    [$ann, $bo, $teacher] = [person(Role::Member), person(Role::Member), person(Role::Instructor)];

    $this->actingAs($ann)->post('/courses/listening/questions', ['question' => 'When is it marked?', 'lesson' => $lesson->id])->assertRedirect();
    $asked = CourseQuestion::sole();
    $this->actingAs($ann)->get("/courses/listening/{$lesson->id}")->assertOk()->assertSee('When is it marked?');
    $this->actingAs($bo)->get("/courses/listening/{$lesson->id}")->assertOk()->assertDontSee('When is it marked?');
    $this->actingAs($bo)->post('/courses/listening/questions', ['question' => 'Me too', 'under' => $asked->id])->assertNotFound();

    $this->actingAs($ann)->get('/admin/questions')->assertForbidden();
    $this->actingAs($teacher)->get('/admin/questions')->assertOk();
    $this->actingAs($teacher)->get("/admin/questions/{$asked->id}")->assertOk();
    $this->actingAs($teacher)->post("/admin/questions/{$asked->id}", ['answer' => 'By Friday.'])->assertRedirect('/admin/questions');

    expect($asked->fresh()->answered_at)->not->toBeNull();
    $this->actingAs($ann)->get('/courses/listening')->assertOk()->assertSee('By Friday.');

    $this->actingAs($ann)->post('/courses/listening/questions', ['question' => 'Thank you', 'under' => $asked->id]);
    expect($asked->fresh()->answered_at)->toBeNull();
});

test('old questions come over once, with their answers, and nobody is told', function () {
    Mail::fake();
    Notification::fake();
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $ann = person(Role::Member);
    $comment = fn (int $id, int $parent, string $email, string $text, string $at) => ['id' => $id, 'parent' => $parent, 'post' => 9, 'author_email' => $email, 'author_name' => 'N', 'content' => ['raw' => $text], 'date_gmt' => $at];
    Http::fake([
        '*/wp/v2/courses*' => Http::response([['id' => 9, 'slug' => 'listening', 'title' => ['rendered' => 'Listening']]]),
        '*/wp/v2/comments*' => Http::response([
            $comment(2, 1, 'teacher@old.example', 'Soon.', '2025-01-02T10:00:00'),
            $comment(1, 0, $ann->email, 'When?', '2025-01-01T10:00:00'),
            $comment(3, 99, $ann->email, 'Lost', '2025-01-03T10:00:00'),
        ]),
    ]);
    $old = app(WordPressImport::class)->from('https://old.example', 'name', 'word');

    expect((new QuestionImport($old))->questions())->toBe(['added' => 2, 'had' => 0])
        ->and((new QuestionImport($old))->questions())->toBe(['added' => 0, 'had' => 2]);
    $asked = CourseQuestion::whereNull('parent_id')->sole();
    expect($asked->only(['course_id', 'user_id', 'body']))->toBe(['course_id' => $course->id, 'user_id' => $ann->id, 'body' => 'When?'])
        ->and($asked->answered_at->toDateString())->toBe('2025-01-02')
        ->and($asked->replies->sole()->staff)->toBeTrue()
        ->and($old->left)->not->toBeEmpty();
    Mail::assertNothingOutgoing();
});
