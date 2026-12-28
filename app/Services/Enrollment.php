<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Course;
use App\Models\Enrollment as Enrolled;
use App\Models\MemberLevel;
use App\Models\Order;
use App\Models\Product;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\User;
use App\Support\Audience;
use App\Support\Money;
use App\Support\Own;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who is in what: enrolling, and what a person may start. */
class Enrollment
{
    /** The program still to be finished before this one, if there is one. */
    public function needs(Program $program, ?User $user): ?Program
    {
        $first = $program->requires;

        if (! $first || $user?->role->editsContent()) {
            return null;
        }

        $done = $user && ProgramStudent::where('user_id', $user->id)->where(fn ($query) => $query
            ->where(fn ($query) => $query->where('program_id', $first->id)->whereNotNull('finished_at'))
            ->orWhere(fn ($query) => $query->where('program_id', $program->id)->where('skip', true)))->exists();

        return $done ? null : $first;
    }

    /** The running enrollment in a course or program, the longest lasting if there are several. */
    public function of(Course|Program|MemberLevel $what, ?User $user): ?Enrolled
    {
        return $user ? Enrolled::running()->where('user_id', $user->id)->where($this->column($what), $what->id)
            ->orderByRaw('ends_at is null desc')->orderByDesc('ends_at')->first() : null;
    }

    /**
     * Whether a course's lessons are open. An enrollment in it, or in a program holding it, opens
     * it. Without one, a course with a price is shut, and one in programs is open only through a
     * program that costs nothing. One with no price in no published program stands on its own.
     *
     * @return array{open: bool, first: ?Program, buy: bool} when shut: what to finish first, and
     *                                                       whether enrolling would open it
     */
    public function course(Course $course, ?User $user): array
    {
        $open = ['open' => true, 'first' => null, 'buy' => false];

        if ($user?->role->editsContent() || $this->of($course, $user)) {
            return $open;
        }

        $programs = $course->programs()->where('published', true)->get();
        $priced = $course->price !== null;

        if ($programs->isEmpty()) {
            return $priced ? ['open' => false, 'first' => null, 'buy' => true] : $open;
        }

        $audience = new Audience($user);
        $first = null;
        $buy = $priced;

        foreach ($programs->filter(fn (Program $program) => $audience->allows($program->audience)) as $program) {
            if ($program->price !== null) {
                if ($this->of($program, $user)) {
                    return $open;
                }

                $buy = true;

                continue;
            }

            $needed = $this->needs($program, $user);

            if (! $needed && ! $priced) {
                return $open;
            }

            $first ??= $needed;
        }

        return ['open' => false, 'first' => $first, 'buy' => $buy];
    }

    /** Whether this person may enroll now, at the price on it. */
    public function offered(Course|Program|MemberLevel $what, User $user): bool
    {
        if ($what instanceof MemberLevel) {
            // Again while it runs adds time. There is nothing to add to one held for good, by purchase or from staff.
            return $what->price !== null && ! Enrolled::running()->where('user_id', $user->id)->where('member_level_id', $what->id)->whereNull('ends_at')->exists()
                && ! ($user->member_level_id && MemberLevel::whereKey($user->member_level_id)->where('rank', '>=', $what->rank)->exists());
        }

        return $what->published && $what->price !== null && (new Audience($user))->allows($what->audience)
            && ! $this->of($what, $user) && ! ($what instanceof Program && $this->needs($what, $user))
            && ! $this->has($what, $user)
            && (! $what->approval || $this->application($what, $user)?->status === 'approved');
    }

    /** What this person last asked about it, and the answer. */
    public function application(Course|Program|MemberLevel $what, User $user): ?Application
    {
        return Application::where('user_id', $user->id)->where($this->column($what), $what->id)->latest('id')->first();
    }

    /** The order they pay: the unpaid one brought up to date, or a new one. One already being paid is left as it is. */
    public function order(Course|Program|MemberLevel $what, User $user, string $language): Order
    {
        $column = $this->column($what);
        $earlier = Order::where('user_id', $user->id)->whereIn('status', ['waiting', 'held'])
            ->whereHas('items', fn ($query) => $query->where($column, $what->id))->latest('id')->first();

        if ($earlier && ($earlier->status === 'held' || $earlier->stock_taken)) {
            return $earlier;
        }

        return DB::transaction(function () use ($earlier, $what, $user, $column, $language) {
            $order = $earlier ?? new Order(['token' => Str::random(40)]);
            $order->fill([
                'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'language' => $language, 'status' => 'waiting',
                'currency' => Money::currency(), 'subtotal' => $what->price, 'shipping' => 0, 'discount' => 0, 'code' => null, 'total' => $what->price, 'paypal_order' => null,
            ])->save();
            $order->items()->delete();
            $order->items()->create([
                $column => $what->id, 'months' => $what->months,
                'title' => $what instanceof MemberLevel ? Own::t($what->name) : $what->shown('title'),
                'kind' => match (true) { $what instanceof MemberLevel => 'membership', $what instanceof Course => 'course', default => 'program' }, 'price' => $what->price, 'quantity' => 1, 'taxable' => false,
            ]);

            return $order;
        });
    }

    /** Already in the course by another way, such as a program that holds it. */
    public function has(Course|Program|MemberLevel $what, User $user): bool
    {
        return $what instanceof Course && ! $user->role->editsContent() && $this->course($what, $user)['open'];
    }

    public function enroll(Course|Program|MemberLevel $what, int $user, ?int $months, ?int $order = null): Enrolled
    {
        // Staff see them on the program's list of students, where finishing is marked.
        if ($what instanceof Program) {
            ProgramStudent::firstOrCreate(['program_id' => $what->id, 'user_id' => $user]);
            app(Progress::class)->settle($what, $user);
        }

        // Renewing a membership early loses nothing: the new time begins where the old ends.
        $from = $what instanceof MemberLevel
            ? Enrolled::running()->where('user_id', $user)->where('member_level_id', $what->id)->orderByDesc('ends_at')->first()?->ends_at
            : null;

        if ($what->library) {
            app(Subscriptions::class)->covered($user);
        }

        return Enrolled::create([
            'user_id' => $user, $this->column($what) => $what->id, 'order_id' => $order,
            'ends_at' => $months ? ($from?->copy() ?? now())->addMonthsNoOverflow($months) : null,
        ]);
    }

    /** Follows what became of an order: paid lets them in, cancelled puts them out. */
    public function follow(Order $order): void
    {
        if ($order->status === 'cancelled') {
            Enrolled::where('order_id', $order->id)->whereNull('ended_at')->update(['ended_at' => now()]);

            return;
        }

        if ($order->status !== 'paid' || ! $order->user_id) {
            return;
        }

        // A product that includes the library for good ends the need to pay for it.
        if (Product::whereIn('id', $order->items()->pluck('product_id'))->where('library', true)->whereNull('library_months')->exists()) {
            app(Subscriptions::class)->covered($order->user_id);
        }

        foreach ($order->items()->get() as $item) {
            $what = match (true) {
                $item->course_id !== null => Course::find($item->course_id),
                $item->program_id !== null => Program::find($item->program_id),
                $item->member_level_id !== null => MemberLevel::find($item->member_level_id),
                default => null,
            };

            if ($what && ! Enrolled::where('order_id', $order->id)->where($this->column($what), $what->id)->exists()) {
                $this->enroll($what, $order->user_id, $item->months, $order->id);
            }
        }
    }

    private function column(Course|Program|MemberLevel $what): string
    {
        return match (true) {
            $what instanceof MemberLevel => 'member_level_id',
            $what instanceof Course => 'course_id',
            default => 'program_id',
        };
    }
}
