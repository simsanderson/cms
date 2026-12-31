<?php

namespace App\Services;

use App\Support\Today;
use App\Models\DiscountCode;
use App\Models\DormAssignment;
use App\Models\Order;
use App\Models\ProgramStudent;
use App\Models\Registration;
use App\Models\Setting;
use App\Models\Term;
use App\Models\TuitionDiscount;
use App\Models\TuitionEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Each student's account. Registering for classes makes the charges, by credit or by term; payments
 * come from PayPal through an order, or are written in by staff.
 */
class Tuition
{
    /** @return array{by: string, rate: int} how this student is charged: by their program's rate, or the site's */
    public static function rate(int $user): array
    {
        $saved = Setting::group('academy');
        $programs = $saved['programs'] ?? [];
        $theirs = ProgramStudent::where('user_id', $user)->whereNull('finished_at')->whereIn('program_id', array_keys($programs))->orderBy('id')->value('program_id');
        $set = $theirs ? $programs[$theirs] : $saved;

        return ['by' => (string) ($set['by'] ?? ''), 'rate' => Money::keep($set['rate'] ?? 0)];
    }

    /**
     * Makes this student's charges for a term agree with the classes they have a place in. What was
     * charged before the term began goes again if they leave; after that, staff decide on a credit.
     */
    public function sync(int $user, Term $term): void
    {
        self::inLanguageOf($user, fn () => $this->write($user, $term));
    }

    /** Lines on an account are read by its student, whoever caused them to be written. */
    public static function inLanguageOf(int $user, \Closure $do): mixed
    {
        $before = app()->getLocale();
        app()->setLocale(User::find($user)?->preferredLocale() ?? $before);

        try {
            return $do();
        } finally {
            app()->setLocale($before);
        }
    }

    private function write(int $user, Term $term): void
    {
        $places = Registration::where('user_id', $user)->where('status', 'registered')
            ->whereHas('schoolClass', fn ($query) => $query->where('term_id', $term->id))->with('schoolClass.course')->get();
        ['by' => $by, 'rate' => $rate] = self::rate($user);
        $fee = Money::keep(Setting::group('academy')['fee'] ?? 0);
        $due = [];
        // Charges that should stay, whether or not they would be made today.
        $keep = [];

        if ($places->isNotEmpty()) {
            $keep = ['term', 'fee'];

            if ($by === 'term') {
                $due['term'] = [$rate, __('Tuition for :term', ['term' => $term->name])];
            }

            foreach ($places as $place) {
                $class = $place->schoolClass;
                $keep[] = 'class:'.$class->id;

                if ($by === 'credit') {
                    $due['class:'.$class->id] = [(int) round($rate * (float) $class->credits), __('Tuition for :class', ['class' => $class->name()])];
                }
            }

            $due['fee'] = [$fee, __('Fee for :term', ['term' => $term->name])];
        }

        // A bed is charged whether or not they have a class.
        $bed = DormAssignment::with('room')->where('user_id', $user)->where('term_id', $term->id)->first();

        if ($bed) {
            $keep[] = 'dorm';
            $line = ['user_id' => $user, 'term_id' => $term->id, 'source' => 'dorm'];
            $what = ['kind' => 'charge', 'description' => Str::limit(__('Room :room, :term', ['room' => $bed->room->label(), 'term' => $term->name]), 240), 'amount' => $bed->room->charge];

            // Until the term begins, a move changes the charge; after that, staff decide.
            if ($term->starts_on->gt(Today::date())) {
                $bed->room->charge > 0 ? TuitionEntry::updateOrCreate($line, $what) : TuitionEntry::where($line)->delete();
            } elseif ($bed->room->charge > 0) {
                TuitionEntry::firstOrCreate($line, $what);
            }
        }

        foreach ($due as $source => [$amount, $description]) {
            if ($amount > 0) {
                TuitionEntry::firstOrCreate(['user_id' => $user, 'term_id' => $term->id, 'source' => $source],
                    ['kind' => 'charge', 'description' => Str::limit($description, 240), 'amount' => $amount]);
            }
        }

        if ($term->starts_on->gt(Today::date())) {
            TuitionEntry::where('user_id', $user)->where('term_id', $term->id)->where('kind', 'charge')->whereNotNull('source')->whereNotIn('source', $keep)->delete();
        }

        $this->discount($user, $term);
    }

    /** What a term's classes cost this student. Fees and charges staff typed are not tuition. */
    private static function tuitionOf(int $user, int $term): int
    {
        return (int) TuitionEntry::where('user_id', $user)->where('term_id', $term)->where('kind', 'charge')
            ->where(fn ($query) => $query->where('source', 'term')->orWhere('source', 'like', 'class:%'))->sum('amount');
    }

    /** Puts the student's discounts on a term's tuition, never taking off more than it comes to. */
    private function discount(int $user, Term $term): void
    {
        $tuition = self::tuitionOf($user, $term->id);
        $left = $tuition;

        foreach (TuitionDiscount::where('user_id', $user)->where(fn ($query) => $query->whereNull('term_id')->orWhere('term_id', $term->id))->orderBy('id')->get() as $one) {
            $off = min($left, $one->percent !== null ? (int) round($tuition * $one->percent / 100) : (int) $one->amount);
            $left -= $off;
            $line = ['user_id' => $user, 'term_id' => $term->id, 'source' => 'discount:'.$one->id];

            if ($off > 0) {
                TuitionEntry::updateOrCreate($line, ['kind' => 'credit', 'description' => Str::limit(__('Discount: :reason', ['reason' => $one->reason]), 240), 'amount' => -$off]);
            } else {
                TuitionEntry::where($line)->delete();
            }
        }
    }

    /** Brings every term still running up to date for one student. */
    public function refresh(int $user): void
    {
        foreach (Term::current()->get() as $term) {
            $this->sync($user, $term);
        }
    }

    /** Takes a discount away: off the terms still running; what a finished term was given stays. */
    public function end(TuitionDiscount $discount): void
    {
        TuitionEntry::where('user_id', $discount->user_id)->where('source', 'discount:'.$discount->id)
            ->whereIn('term_id', Term::current()->pluck('id'))->delete();

        if ($discount->code) {
            DiscountCode::where('code', $discount->code)->where('uses', '>', 0)->decrement('uses');
        }

        $discount->delete();
        $this->refresh($discount->user_id);
    }

    /** A code typed by a student comes off one term's tuition, once. Returns why not, or null when done. */
    public function redeem(User $user, ?string $typed): ?string
    {
        $code = DiscountCode::named($typed);

        if (! $code?->tuition) {
            return __('That code cannot be used on this.');
        }

        if (TuitionDiscount::where('user_id', $user->id)->where('code', $code->code)->exists()) {
            return __('You have used that code already.');
        }

        $term = Term::current()->orderBy('starts_on')->get()->first(fn (Term $term) => self::tuitionOf($user->id, $term->id) > 0);

        if (! $term) {
            return __('Register for a class first; the code comes off its tuition.');
        }

        if (! $code->usable(self::tuitionOf($user->id, $term->id)) || ($code->percent === null && ! $code->amount)) {
            return __('That code cannot be used on this.');
        }

        // One statement, so two cannot both have the last use.
        if (! DiscountCode::whereKey($code->id)->where(fn ($query) => $query->whereNull('most_uses')->orWhereColumn('uses', '<', 'most_uses'))->increment('uses')) {
            return __('That code has been used up.');
        }

        TuitionDiscount::create(['user_id' => $user->id, 'term_id' => $term->id, 'percent' => $code->percent, 'amount' => $code->amount, 'reason' => $code->code, 'code' => $code->code]);
        $this->sync($user->id, $term);

        return null;
    }

    /** For those registered before the rates were set. */
    public function syncAll(): void
    {
        foreach (Term::current()->get() as $term) {
            Registration::where('status', 'registered')->whereHas('schoolClass', fn ($query) => $query->where('term_id', $term->id))
                ->distinct()->pluck('user_id')->merge(DormAssignment::where('term_id', $term->id)->pluck('user_id'))->unique()
                ->each(fn (int $user) => $this->sync($user, $term));
        }
    }

    public static function balance(int $user): int
    {
        return (int) TuitionEntry::where('user_id', $user)->sum('amount');
    }

    /** What is still to arrive by set payments already agreed to, or is held by PayPal. */
    public static function scheduled(int $user): int
    {
        return (int) Order::where('user_id', $user)->whereIn('status', ['paid', 'held'])
            ->whereHas('items', fn ($query) => $query->where('kind', 'tuition'))->with('plan')->get()
            ->sum(function (Order $order) {
                if ($order->status === 'held') {
                    return $order->total;
                }

                return $order->plan?->running() ? max(0, $order->total - $order->plan->paid * $order->plan->amount) : 0;
            });
    }

    /** What they may be asked to pay today. */
    public static function due(int $user): int
    {
        return max(0, self::balance($user) - self::scheduled($user));
    }

    /** Writes on the account what has arrived for a tuition order. */
    public function post(Order $order): void
    {
        if (! $order->user_id || ! $order->items()->where('kind', 'tuition')->exists()) {
            return;
        }

        $plan = $order->plan()->first();
        $got = match (true) {
            // Stopped part way: what arrived is still theirs unless it was given back.
            $order->status === 'cancelled' && $plan !== null && $order->money_back !== 'all' => min($order->total, $plan->paid * $plan->amount),
            ! in_array($order->status, ['paid', 'sent'], true) => 0,
            $plan !== null && $order->capture === null => min($order->total, $plan->paid * $plan->amount),
            default => max(0, $order->total - $order->refunded),
        };
        $line = ['user_id' => $order->user_id, 'source' => 'order:'.$order->id];

        if ($got === 0) {
            TuitionEntry::where($line)->delete();

            return;
        }

        TuitionEntry::updateOrCreate($line, ['kind' => 'payment', 'description' => self::inLanguageOf($order->user_id, fn () => __('Paid online, order :number', ['number' => $order->number()])), 'amount' => -$got]);
    }

    /** Whether the site holds registration and transcripts while money is owed, and this person owes it. */
    public static function held(User $user, ?Term $registeringFor = null): bool
    {
        if (empty(Setting::group('academy')['hold'])) {
            return false;
        }

        // Charges of the term being registered for are not yet late.
        $fresh = $registeringFor ? max(0, (int) TuitionEntry::where('user_id', $user->id)->where('term_id', $registeringFor->id)->sum('amount')) : 0;

        return self::due($user->id) > $fresh;
    }

    /** The order a student pays: the unfinished one brought up to date, or a new one. */
    public function order(User $user, int $amount, string $language): Order
    {
        $earlier = Order::where('user_id', $user->id)->where('status', 'waiting')
            ->whereHas('items', fn ($query) => $query->where('kind', 'tuition'))->latest('id')->first();

        if ($earlier) {
            app(PaymentPlans::class)->release($earlier);
            $earlier->refresh();
        }

        // One already at PayPal is finished first, so nothing is paid twice.
        if ($earlier?->stock_taken) {
            if ($earlier->total <= self::due($user->id) || Payments::unconfirmed($earlier)) {
                return $earlier;
            }

            $earlier->update(['status' => 'cancelled']);
            $earlier = null;
        }

        return DB::transaction(function () use ($earlier, $user, $amount, $language) {
            $order = $earlier ?? new Order(['token' => Str::random(40)]);
            $order->fill([
                'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'language' => $language, 'status' => 'waiting',
                'currency' => Money::currency(), 'subtotal' => $amount, 'shipping' => 0, 'discount' => 0, 'code' => null, 'total' => $amount, 'paypal_order' => null,
            ])->save();
            $order->items()->delete();
            $order->items()->create(['title' => __('Tuition and fees'), 'kind' => 'tuition', 'price' => $amount, 'quantity' => 1, 'taxable' => false]);

            return $order;
        });
    }

    public function tell(User $user): array
    {
        $user->forceFill(['tuition_reminded_at' => now()])->saveQuietly();

        return app(Notifier::class)->send([$user], fn () => __('Your tuition account'),
            fn () => __('You owe :amount.', ['amount' => Money::show(self::due($user->id))]), url('/academy/account'), [], 'payments');
    }

    /** A few at a time, as visits come in: no scheduled task is needed on the host. */
    public function remind(): void
    {
        $days = (int) (Setting::group('academy')['remind'] ?? 14);

        if (! Academy::on() || $days < 1) {
            return;
        }

        $owing = TuitionEntry::select('user_id')->groupBy('user_id')->havingRaw('sum(amount) > 0');

        User::whereIn('id', $owing)
            // A few days' grace after a new charge.
            ->whereNotIn('id', TuitionEntry::select('user_id')->where('kind', 'charge')->where('created_at', '>', now()->subDays(3)))
            ->where(fn ($query) => $query->whereNull('tuition_reminded_at')->orWhere('tuition_reminded_at', '<', now()->subDays($days)))
            // Those covered by set payments are passed over, so they cannot crowd out the rest.
            ->lazyById(50)->filter(fn (User $user) => self::due($user->id) > 0)->take(10)
            ->each(fn (User $user) => $this->tell($user));
    }
}
