<?php

use App\Enums\Role;
use App\Models\Course;
use App\Models\Video;

test('a library video that is a lesson video is kept in the lesson only', function () {
    $course = Course::create(['title' => 'Listening', 'slug' => 'listening', 'audience' => 'members', 'published' => true]);
    $lesson = $course->lessons()->create(['title' => 'One', 'position' => 1, 'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'published' => true]);
    $video = Video::create(['title' => 'Listening: One', 'slug' => 'one', 'video_url' => 'https://youtu.be/abcdefghijk', 'published' => true]);
    // The same video taught in a single-class copy made earlier or later: the program's course wins.
    $copy = Course::create(['title' => 'Listening alone', 'slug' => 'alone', 'audience' => 'members', 'published' => true]);
    $copy->lessons()->create(['title' => 'One', 'position' => 1, 'video_url' => 'https://www.youtube.com/watch?v=abcdefghijk', 'published' => true]);
    \App\Models\Program::create(['title' => 'Certificate', 'slug' => 'certificate', 'audience' => 'members'])->courses()->attach($course->id, ['position' => 1]);
    Video::linkLessons();

    expect($video->fresh()->getRawOriginal('video_url'))->toBeNull()->and($video->fresh()->lesson_id)->toBe($lesson->id);

    $lesson->update(['video_url' => 'https://www.youtube.com/watch?v=zzzzzzzzzzz']);
    expect($video->fresh()->video_url)->toBe('https://www.youtube.com/watch?v=zzzzzzzzzzz');

    $editor = person(Role::Editor);
    $this->actingAs($editor)->get('/library/one')->assertOk()->assertSee('zzzzzzzzzzz');
    $this->actingAs($editor)->put("/admin/videos/{$video->id}", ['title' => 'Listening: One', 'slug' => 'one', 'lesson_id' => $lesson->id, 'published' => true])->assertSessionHasNoErrors();
    expect($video->fresh()->lesson_id)->toBe($lesson->id);
    $this->actingAs($editor)->put("/admin/videos/{$video->id}", ['title' => 'Listening: One', 'slug' => 'one'])->assertSessionHasErrors('video_url');

    // The library keeps playing it when the course goes.
    $course->delete();
    expect($video->fresh()->lesson_id)->toBeNull()->and($video->fresh()->video_url)->toContain('zzzzzzzzzzz');
});
