<?php

use App\Enums\Role;
use App\Models\Application;
use App\Models\Course;

test('the dashboard says what is waiting, and applications are filtered and answered together', function () {
    $editor = person(Role::Editor);
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $one = Application::create(['user_id' => person(Role::Member)->id, 'course_id' => $course->id, 'status' => 'waiting']);
    $two = Application::create(['user_id' => person(Role::Member)->id, 'course_id' => $course->id, 'status' => 'declined']);

    $this->actingAs($editor)->get('/admin')->assertOk()
        ->assertInertia(fn ($page) => $page->component('dashboard')->where('waiting.0.url', '/admin/applications')->where('waiting.0.count', 1));
    $this->actingAs($editor)->get('/admin/applications')->assertInertia(fn ($page) => $page->has('rows', 1)->where('filters.0.value', 'waiting'));
    $this->actingAs($editor)->get('/admin/applications?status=all&for=c'.$course->id)->assertInertia(fn ($page) => $page->has('rows', 2));
    $this->actingAs($editor)->get('/admin/applications?status=nonsense')->assertInertia(fn ($page) => $page->has('rows', 2));

    // Only those still waiting are answered.
    $this->actingAs($editor)->post('/admin/applications/approve', ['ids' => [$one->id, $two->id]])->assertSessionHasNoErrors();
    expect($one->fresh()->status)->toBe('approved')->and($two->fresh()->status)->toBe('declined');
    $this->actingAs(person(Role::Member))->post('/admin/applications/decline', ['ids' => [$one->id]])->assertForbidden();
});

test('every list with filters opens with each of them chosen', function () {
    $owner = person(Role::Owner, true);

    foreach (['applications', 'marking', 'questions', 'enrollments', 'users', 'orders', 'courses', 'products', 'videos', 'pages', 'posts'] as $screen) {
        $page = $this->actingAs($owner)->get("/admin/$screen")->assertOk()->viewData('page');

        foreach ($page['props']['filters'] as $filter) {
            foreach ($filter['options'] as $option) {
                $this->actingAs($owner)->get("/admin/$screen?{$filter['key']}=".urlencode($option['value']))->assertOk();
            }
        }
    }
});
