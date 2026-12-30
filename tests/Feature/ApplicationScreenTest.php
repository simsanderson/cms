<?php

use App\Enums\Role;
use App\Models\Application;
use App\Models\Course;

test('an application can be opened and read before it is answered', function () {
    $who = person(Role::Member);
    $who->forceFill(['answers' => [['key' => 'why', 'label' => 'Why', 'value' => 'To serve']]])->save();
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $one = Application::create(['user_id' => $who->id, 'course_id' => $course->id, 'note' => 'Please', 'status' => 'waiting']);

    $this->actingAs(person(Role::Editor))->get("/admin/applications/{$one->id}")->assertOk()
        ->assertInertia(fn ($page) => $page->component('application')->where('applied', 'Listening')->where('note', 'Please')->where('answers.0.value', 'To serve')->has('actions', 2));
    $this->actingAs($who)->get("/admin/applications/{$one->id}")->assertForbidden();
});
