<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Submission;
use App\Models\User;
use App\Support\VideoLink;
use Illuminate\Support\Carbon;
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
     * The day a course's lessons open to someone who has not waited long enough since joining;
     * null when nothing holds them back. Anyone who has already begun is never held.
     */
    public function opensOn(Course $course, ?User $user): ?Carbon
    {
        if (! $course->opens_after_days || ! $user || $user->role->editsContent()) {
            return null;
        }

        $joined = Enrollment::running()->where('user_id', $user->id)
            ->where(fn ($query) => $query->where('course_id', $course->id)->orWhereIn('program_id', $course->programs()->pluck('programs.id')))
            ->orderBy('created_at')->first()?->created_at;
        $on = $joined?->copy()->addDays($course->opens_after_days);

        if (! $on || $on->isPast()) {
            return null;
        }

        $begun = $this->lessons($course, $user->id)->isNotEmpty()
            || Submission::where('user_id', $user->id)->whereIn('work_id', $course->works()->pluck('id'))->exists();

        return $begun ? null : $on;
    }

    /**
     * The lessons this person may open. Where a course is taken in order, that is every one
     * finished and the first after an unbroken run of them; otherwise all of them.
     *
     * @param  Collection<int, Lesson>  $lessons  in order
     * @return Collection<int, int>
     */
    public function open(Course $course, ?User $user, Collection $lessons): Collection
    {
        if ($this->opensOn($course, $user)) {
            return collect();
        }

        if (! $course->in_order || $user?->role->editsContent()) {
            return $lessons->pluck('id');
        }

        $done = $user ? $this->lessons($course, $user->id) : collect();
        $reached = true;

        return $lessons->filter(function (Lesson $lesson) use ($done, &$reached) {
            $finished = $done->contains($lesson->id);
            $open = $reached || $finished;
            $reached = $reached && $finished;

            return $open;
        })->pluck('id')->values();
    }

    /** @return list<string> the videos a lesson has: an uploaded file, a YouTube or Vimeo link, or both */
    public function videos(Lesson $lesson): array
    {
        return array_values(array_filter([$lesson->video ? 'file' : null, VideoLink::embed($lesson->video_url) ? 'link' : null]));
    }

    /** Whether every video in it has been watched to the end. One with no video has nothing to watch. */
    public function watched(Lesson $lesson, int $user): bool
    {
        $ended = DB::table('lesson_watching')->where('user_id', $user)->where('lesson_id', $lesson->id)->where('ended', true)->pluck('source')->all();

        return array_diff($this->videos($lesson), $ended) === [];
    }

    /** @return array<string, int> how many seconds into each of its videos they have been */
    public function positions(Lesson $lesson, int $user): array
    {
        return DB::table('lesson_watching')->where('user_id', $user)->where('lesson_id', $lesson->id)->pluck('seconds', 'source')->map(fn ($seconds) => (int) $seconds)->all();
    }

    public function watch(Lesson $lesson, int $user, string $source, int $seconds, bool $ended): void
    {
        $row = ['user_id' => $user, 'lesson_id' => $lesson->id, 'source' => $source];
        DB::table('lesson_watching')->insertOrIgnore($row);
        DB::table('lesson_watching')->where($row)->where('seconds', '<', $seconds)->update(['seconds' => $seconds]);

        if ($ended) {
            DB::table('lesson_watching')->where($row)->update(['ended' => true]);
        }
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
        if ($this->course($course, $user)->complete) {
            $this->passed($course, $user);
        } else {
            $this->settlePrograms($course, $user);
        }
    }

    /** The course counts as done, by its lessons or by a passing grade in a class of it. */
    public function passed(Course $course, int $user): void
    {
        // Kept from the first time, whatever is added to the course later.
        DB::table('course_finishes')->insertOrIgnore(['user_id' => $user, 'course_id' => $course->id, 'finished_at' => now()]);

        if ($course->certificate) {
            app(Certificates::class)->award($course, $user);
        }

        $this->settlePrograms($course, $user);
    }

    private function settlePrograms(Course $course, int $user): void
    {
        foreach ($course->programs()->where('published', true)->get() as $program) {
            $this->settle($program, $user);
        }
    }

    /** Finishes a program whose courses are all complete, whether that happened before or after joining it. */
    public function settle(Program $program, int $user): void
    {
        $record = ProgramStudent::where('program_id', $program->id)->where('user_id', $user)->first();

        if (! $program->published || $record?->finished_at || (! $record && $program->price !== null)) {
            return;
        }

        $all = $this->program($program, $user);

        if ($all->of > 0 && $all->done === $all->of) {
            ProgramStudent::updateOrCreate(['program_id' => $program->id, 'user_id' => $user], ['finished_at' => now()]);

            if ($program->certificate) {
                app(Certificates::class)->award($program, $user);
            }
        }
    }
}
