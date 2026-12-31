<?php

namespace App\Services;

use App\Support\Today;
use App\Models\Enrollment;
use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audience;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Registering for classes: seats, the waiting list, and opening the course to those who have a place. */
class Academy
{
    public const STATES = ['present', 'late', 'absent', 'excused'];

    public function __construct(private Notifier $notifier) {}

    public static function on(): bool
    {
        return (bool) (Setting::group('academy')['on'] ?? false);
    }

    /** Why this person may not register for the class themselves, or null. */
    public function refusal(SchoolClass $class, User $user): ?string
    {
        if (! $class->published || ! $class->course->published || ! (new Audience($user))->allows($class->course->audience) || $user->pending) {
            return __('This class is not open to you.');
        }

        if (! $class->term->registering()) {
            return __('Registration is not open.');
        }

        if (Tuition::held($user, $class->term)) {
            return __('Pay what you owe before you register.');
        }

        if ($class->requires_course_id && ! DB::table('course_finishes')->where('user_id', $user->id)->where('course_id', $class->requires_course_id)->exists()) {
            return __('Finish :course first.', ['course' => $class->requires->title]);
        }

        return null;
    }

    /** A place if there is one, otherwise the end of the line. Staff may add anyone. */
    public function register(SchoolClass $class, User $user, bool $byStaff = false): Registration
    {
        if (! $byStaff && $refusal = $this->refusal($class, $user)) {
            throw new RuntimeException($refusal);
        }

        return DB::transaction(function () use ($class, $user) {
            // Held while the seats are counted, so two cannot take the last one.
            SchoolClass::whereKey($class->id)->lockForUpdate()->first();
            $place = Registration::firstOrNew(['class_id' => $class->id, 'user_id' => $user->id]);

            if (in_array($place->status, ['registered', 'waiting'], true)) {
                return $place;
            }

            $place->fill(['status' => $class->full() ? 'waiting' : 'registered', 'queued_at' => now(), 'enrollment_id' => null])->save();

            if ($place->status === 'registered') {
                $this->open($place, $class);
                app(Tuition::class)->sync($user->id, $class->term);
            }

            return $place;
        });
    }

    public function drop(Registration $place): void
    {
        $had = $place->status === 'registered';
        $this->shut($place);
        $place->update(['status' => 'dropped', 'enrollment_id' => null]);

        if ($had) {
            app(Tuition::class)->sync($place->user_id, $place->schoolClass->term);
            $this->fill($place->schoolClass);
        }
    }

    /** Gives free seats to those longest in line, and tells them. */
    public function fill(SchoolClass $class): void
    {
        // A class that is over, or graded, takes nobody more.
        if ($class->released_at !== null || $class->term->ends_on->lt(Today::date())) {
            return;
        }

        while (! $class->full()) {
            $next = $class->registrations()->where('status', 'waiting')->orderBy('queued_at')->orderBy('id')->with('user')->first();

            if (! $next) {
                return;
            }

            $next->update(['status' => 'registered']);
            $this->open($next, $class);
            app(Tuition::class)->sync($next->user_id, $class->term);
            $this->notifier->send([$next->user], fn () => __('You have a seat in :class', ['class' => $class->name()]),
                fn () => __('A place came free and you were moved in from the waiting list.')."\n".$class->when(), url('/academy'));
        }
    }

    private function open(Registration $place, SchoolClass $class): void
    {
        if (app(\App\Services\Enrollment::class)->of($class->course, $place->user)) {
            return;
        }

        $place->update(['enrollment_id' => Enrollment::create(['user_id' => $place->user_id, 'course_id' => $class->course_id])->id]);
    }

    /** Ends the access this registration gave, unless another class of the course still holds them. */
    private function shut(Registration $place): void
    {
        if (! $place->enrollment_id) {
            return;
        }

        $other = Registration::where('user_id', $place->user_id)->where('status', 'registered')->whereKeyNot($place->id)
            ->whereHas('schoolClass', fn ($query) => $query->where('course_id', $place->schoolClass->course_id))->first();

        if ($other) {
            $other->update(['enrollment_id' => $place->enrollment_id]);
        } else {
            Enrollment::whereKey($place->enrollment_id)->whereNull('ended_at')->update(['ended_at' => now()]);
        }
    }
}
