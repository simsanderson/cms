<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Page;
use App\Models\Product;
use App\Services\Changes;

test('a course, a lesson and a product keep each save, show what changed, and can go back', function () {
    $this->actingAs(person(Role::Owner, twoStep: true));
    $course = Course::create(['title' => 'Grief', 'slug' => 'grief', 'body' => '<p>One.</p><p>Two.</p>', 'audience' => 'members']);
    $lesson = $course->lessons()->create(['title' => 'First', 'position' => 1]);
    $product = Product::create(['title' => 'Book', 'slug' => 'book', 'price' => 500]);
    $course->update(['body' => '<p>One.</p><p>Three.</p>']);
    $lesson->update(['title' => 'Opening']);
    $product->update(['price' => 750]);
    // Moving a lesson is not writing it.
    $lesson->update(['position' => 2]);

    expect($lesson->revisions()->count())->toBe(2);
    $this->get("/admin/courses/{$course->id}/history")->assertOk()->assertSee('Three.')->assertSee('removed');
    $this->get("/admin/lessons/{$lesson->id}/history")->assertOk()->assertSee('Opening');
    $this->get("/admin/products/{$product->id}/history")->assertOk()->assertSee('7.50');

    $first = $course->revisions()->oldest('id')->first();
    $this->post("/admin/courses/{$course->id}/history/{$first->id}")->assertSessionHasNoErrors();
    expect($course->fresh()->body)->toBe('<p>One.</p><p>Two.</p>');
    $this->post("/admin/courses/{$course->id}/history/".$lesson->revisions()->value('id'))->assertNotFound();
});

test('only what differs is shown, and history is not for members', function () {
    $lines = Changes::between(['body' => '<p>a</p><p>b</p><p>c</p><p>d</p>'], ['body' => '<p>a</p><p>b</p><p>x</p><p>d</p>'])[0]['lines'];
    expect(array_column($lines, 'text'))->toBe(['b', 'c', 'x', 'd'])->and(array_column($lines, 'kind'))->toBe(['same', 'removed', 'added', 'same']);

    $page = Page::create(['title' => 'About', 'slug' => 'about']);
    $this->actingAs(person(Role::Member))->get("/admin/pages/{$page->id}/history")->assertForbidden();
    $this->actingAs(person(Role::Editor))->get("/admin/pages/{$page->id}/history")->assertOk();
});
