<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\LibrarySubscription;
use App\Models\MemberLevel;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Who may watch the video library: staff, subscribers, and those whom something they bought or were
 * given includes it for, while they have it and for as long after as that thing says.
 */
class Library
{
    public function __construct(private Subscriptions $subscriptions) {}

    /** @return object{open: bool, until: ?CarbonInterface} until is null where no end is known */
    public function access(?User $user): object
    {
        $shut = (object) ['open' => false, 'until' => null];

        if (! $user) {
            return $shut;
        }

        if ($user->role->editsContent()) {
            return (object) ['open' => true, 'until' => null];
        }

        $ends = [];

        foreach ($this->grants($user) as $end) {
            // Held with no end known beats any date.
            if ($end === null) {
                return (object) ['open' => true, 'until' => null];
            }

            $ends[] = $end;
        }

        return $ends ? (object) ['open' => true, 'until' => collect($ends)->max()] : $shut;
    }

    /** @return iterable<int, ?CarbonInterface> one for each thing that opens it now */
    private function grants(User $user): iterable
    {
        // A renewal not yet heard of is asked after before anyone is turned away.
        foreach (LibrarySubscription::where('user_id', $user->id)->where('status', 'active')->get() as $one) {
            if (! $one->paid_until?->isFuture() && ! $one->checked_at?->gt(now()->subMinutes(5))) {
                $this->subscriptions->check($one);
            }
        }

        foreach (LibrarySubscription::where('user_id', $user->id)->where('paid_until', '>', now())->pluck('paid_until') as $until) {
            yield $until;
        }

        // A level staff gave, their own or a group's.
        $given = array_filter([$user->member_level_id, ...$user->groups()->pluck('member_level_id')]);

        if (MemberLevel::whereIn('id', $given)->where('library', true)->exists()) {
            yield null;
        }

        $enrollments = Enrollment::where('user_id', $user->id)->get();

        foreach (MemberLevel::where('library', true)->get() as $level) {
            foreach ($enrollments->where('member_level_id', $level->id)->whereNull('ended_at') as $one) {
                $end = $one->ends_at;

                if ($end === null || $level->library_months === null) {
                    yield null;
                } elseif (($last = $end->copy()->addMonthsNoOverflow($level->library_months))->isFuture()) {
                    yield $last;
                }
            }
        }

        $records = ProgramStudent::where('user_id', $user->id)->get()->keyBy('program_id');

        foreach (Program::where('library', true)->get() as $program) {
            $record = $records->get($program->id);
            yield from $this->studied($program, $enrollments->where('program_id', $program->id), $record?->finished_at, $record !== null);
        }

        $finished = DB::table('course_finishes')->where('user_id', $user->id)->pluck('finished_at', 'course_id');

        foreach (Course::where('library', true)->get() as $course) {
            $at = $finished->get($course->id);
            yield from $this->studied($course, $enrollments->where('course_id', $course->id), $at ? \Illuminate\Support\Carbon::parse($at) : null, false);
        }

        $bought = OrderItem::whereIn('product_id', Product::where('library', true)->pluck('id'))
            ->whereHas('order', fn ($query) => $query->whereIn('status', ['paid', 'sent'])->where(fn ($query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [$user->email])))
            ->with('order')->get();
        $products = Product::whereIn('id', $bought->pluck('product_id'))->get()->keyBy('id');

        foreach ($bought as $item) {
            $months = $products->get($item->product_id)->library_months;

            if ($months === null) {
                yield null;
            } elseif (($last = ($item->order->paid_at ?? $item->order->created_at)->copy()->addMonthsNoOverflow($months))->isFuture()) {
                yield $last;
            }
        }
    }

    /** A course or program: open while studying it, and after finishing for as long as it says. */
    private function studied(Course|Program $what, $enrollments, ?CarbonInterface $finished, bool $listed): iterable
    {
        // Every enrollment called off or ended by staff: what it included went with it.
        if ($enrollments->isNotEmpty() && $enrollments->whereNull('ended_at')->isEmpty()) {
            return;
        }

        if ($finished) {
            if ($what->library_months === null) {
                yield null;
            } elseif (($last = $finished->copy()->addMonthsNoOverflow($what->library_months))->isFuture()) {
                yield $last;
            }

            return;
        }

        foreach ($enrollments->whereNull('ended_at') as $one) {
            if ($one->ends_at === null || $one->ends_at->isFuture()) {
                yield $one->ends_at;
            }
        }

        // Put on a program's list by staff, with nothing to buy or run out.
        if ($listed && $enrollments->isEmpty()) {
            yield null;
        }
    }
}
