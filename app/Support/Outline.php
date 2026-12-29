<?php

namespace App\Support;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Submission;
use App\Models\User;
use App\Services\Enrollment;
use App\Services\Progress;

/** A course as one person sees it: its lessons and work in order, what is done and what is still shut. */
class Outline
{
    public static function for(Course $course, ?User $user): object
    {
        $editor = (bool) $user?->role->editsContent();
        $progress = app(Progress::class);
        $lessons = $course->lessons()->when(! $editor, fn ($query) => $query->where('published', true))->get();
        $works = $course->works()->when(! $editor, fn ($query) => $query->where('published', true))->get();
        $open = app(Enrollment::class)->course($course, $user)['open'];
        $may = $open ? $progress->open($course, $user, $lessons) : collect();
        $done = $user ? $progress->lessons($course, $user->id) : collect();
        // The latest thing handed in for each, unless one has passed, which stays passed.
        $handed = $user ? Submission::where('user_id', $user->id)->whereIn('work_id', $works->pluck('id'))->orderBy('id')->get()
            ->groupBy('work_id')->map(fn ($all) => $all->firstWhere('status', 'passed') ?? $all->last()) : collect();

        return (object) [
            'open' => $open, 'lessons' => $lessons, 'works' => $works, 'may' => $may, 'done' => $done, 'handed' => $handed,
            'progress' => $user ? $progress->course($course, $user->id) : null,
            'next' => $lessons->first(fn (Lesson $one) => $may->contains($one->id) && ! $done->contains($one->id)),
            'certificate' => $user ? Certificate::where('user_id', $user->id)->where('course_id', $course->id)->whereNull('withdrawn_at')->first() : null,
        ];
    }

    /** What mostly is in a lesson, for the mark beside its name. */
    public static function kind(Lesson $lesson): string
    {
        return match (true) {
            $lesson->video_id !== null || filled($lesson->video_url) => 'video',
            $lesson->audio_id !== null => 'audio',
            filled($lesson->files) => 'document',
            default => 'text',
        };
    }
}
