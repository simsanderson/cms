<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Submission;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** How far each person has got. Nothing here ends when an enrollment does. */
class Progress
{
    /** @return Collection<int, int> the ids of the course's lessons this person has finished */
    public function lessons(Course $course, int $user): Collection
    {
        return DB::table('lesson_progress')->where('user_id', $user)
            ->whereIn('lesson_id', $course->lessons()->where('published', true)->pluck('id'))->pluck('lesson_id')->map(fn ($id) => (int) $id);
    }

    public function mark(int $lesson, int $user, bool $finished): void
    {
        $row = ['user_id' => $user, 'lesson_id' => $lesson];

        $finished
            ? DB::table('lesson_progress')->insertOrIgnore($row + ['finished_at' => now()])
            : DB::table('lesson_progress')->where($row)->delete();
    }

    /**
     * A course is complete when every lesson is finished and every assignment and test passed.
     * One with nothing in it is never complete.
     *
     * @return object{done: int, of: int, passed: int, works: int, started: bool, complete: bool}
     */
    public function course(Course $course, int $user): object
    {
        $of = $course->lessons()->where('published', true)->count();
        $done = $this->lessons($course, $user)->count();
        $works = $course->works()->where('published', true)->pluck('id');
        $passed = Submission::where('user_id', $user)->where('status', 'passed')->whereIn('work_id', $works)->distinct()->count('work_id');

        return (object) [
            'done' => $done, 'of' => $of, 'passed' => $passed, 'works' => $works->count(),
            'started' => $done > 0 || $passed > 0,
            'complete' => $of + $works->count() > 0 && $done === $of && $passed === $works->count(),
        ];
    }

    /** @return object{done: int, of: int} how many of the program's courses are complete */
    public function program(Program $program, int $user): object
    {
        $courses = $program->courses()->where('published', true)->get();

        return (object) ['done' => $courses->filter(fn (Course $course) => $this->course($course, $user)->complete)->count(), 'of' => $courses->count()];
    }

    /**
     * Finishes each program this completes. One with a price only for those who have been its
     * student. Finishing is never taken back here: a lesson added later does not undo it.
     */
    public function finish(Course $course, int $user): void
    {
        foreach ($course->programs()->where('published', true)->get() as $program) {
            $record = ProgramStudent::where('program_id', $program->id)->where('user_id', $user)->first();

            if ($record?->finished_at || (! $record && $program->price !== null)) {
                continue;
            }

            $all = $this->program($program, $user);

            if ($all->of > 0 && $all->done === $all->of) {
                ProgramStudent::updateOrCreate(['program_id' => $program->id, 'user_id' => $user], ['finished_at' => now()]);
            }
        }
    }
}
