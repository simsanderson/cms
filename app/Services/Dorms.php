<?php

namespace App\Services;

use App\Models\DormAssignment;
use App\Models\DormRoom;
use App\Models\Term;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/** Giving out beds. Staff choose; the room's charge goes on the student's account. */
class Dorms
{
    public function __construct(private Tuition $tuition, private Notifier $notifier) {}

    /** Puts a student in a room for a term, moving them from any other. Says why not by throwing. */
    public function assign(DormRoom $room, Term $term, User $student, ?int $bed, ?string $sex): DormAssignment
    {
        $sex = $student->sex ?: $sex;

        if ($room->for && ! $sex) {
            throw new RuntimeException(__('Say whether this student is a man or a woman; this room is kept for one of them.'));
        }

        if ($room->for && $room->for !== ($sex === 'male' ? 'men' : 'women')) {
            throw new RuntimeException($room->for === 'men' ? __('This room is for men.') : __('This room is for women.'));
        }

        $assignment = DB::transaction(function () use ($room, $term, $student, $bed) {
            // Held while the beds are counted, so two cannot be given the last one.
            DormRoom::whereKey($room->id)->lockForUpdate()->first();
            $taken = DormAssignment::where('room_id', $room->id)->where('term_id', $term->id)->where('user_id', '!=', $student->id)->pluck('bed');
            $mine = DormAssignment::where('term_id', $term->id)->where('user_id', $student->id)->first();
            $bed ??= $mine?->room_id === $room->id ? $mine->bed : collect(range(1, $room->beds))->first(fn (int $one) => ! $taken->contains($one));

            if ($bed === null) {
                throw new RuntimeException(__('This room is full for that term.'));
            }

            if ($bed < 1 || $bed > $room->beds || $taken->contains($bed)) {
                throw new RuntimeException(__('That bed is not free.'));
            }

            return DormAssignment::updateOrCreate(['term_id' => $term->id, 'user_id' => $student->id], ['room_id' => $room->id, 'bed' => $bed]);
        });

        if (! $student->sex && $sex) {
            $student->forceFill(['sex' => $sex])->saveQuietly();
        }

        $this->tuition->sync($student->id, $term);

        if ($assignment->wasRecentlyCreated || $assignment->wasChanged()) {
            $this->notifier->send([$student], fn () => __('Your room for :term', ['term' => $term->name]),
                fn () => __(':room, bed :bed', ['room' => $room->label(), 'bed' => $assignment->bed]), url('/account#classes'));
        }

        return $assignment;
    }

    public function moveOut(DormAssignment $assignment): void
    {
        $assignment->delete();
        $this->tuition->sync($assignment->user_id, $assignment->term);
    }
}
