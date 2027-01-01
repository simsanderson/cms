<?php

namespace App\Services;

use App\Support\Told;
use App\Models\LibrarySubscription;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/**
 * The video library paid for by the month or the year. PayPal takes each payment until it is
 * stopped; this site asks it what has arrived, and the library stays open for what was paid for.
 */
class Subscriptions
{
    /** Days past the end of what was paid for, while the next payment comes through. */
    private const GRACE = 3;

    public function __construct(private PayPal $paypal, private Notifier $notifier) {}

    /** @return array<string, int> 'month' and 'year' => what each costs, where offered */
    public function prices(): array
    {
        $saved = Setting::group('library');

        return $this->paypal->configured()
            ? array_filter(['month' => (int) ($saved['monthly'] ?? 0), 'year' => (int) ($saved['yearly'] ?? 0)])
            : [];
    }

    /** What the first year costs, where it differs from the years after. */
    public function firstYear(): ?int
    {
        $first = (int) (Setting::group('library')['first_yearly'] ?? 0);

        return $first > 0 && isset($this->prices()['year']) && $first !== $this->prices()['year'] ? $first : null;
    }

    /** Where to send the buyer to agree to it; null if there is nothing to agree to. */
    public function start(User $user, string $every): ?string
    {
        $amount = $this->prices()[$every] ?? null;

        if (! $amount) {
            return null;
        }

        // One they have already agreed to must not be joined by a second.
        foreach (LibrarySubscription::where('user_id', $user->id)->whereIn('status', ['pending', 'active'])->get() as $one) {
            $this->check($one);

            if ($one->fresh()->charging()) {
                return null;
            }
        }

        $currency = Money::currency();
        $product = Cache::rememberForever('paypal-product:'.sha1((Setting::group('paypal')['client_id'] ?? '').($this->paypal->live() ? 'live' : 'test')), fn () => $this->paypal->createProduct(config('app.name')));
        $first = $every === 'year' ? $this->firstYear() : null;
        $made = $this->paypal->createSubscription(
            $product, __('Video library'), Money::typed($amount, $currency), $currency, 0,
            url('/library/subscribed'), url('/library'), 'library-'.Str::uuid(), strtoupper($every), $first ? Money::typed($first, $currency) : null,
        );

        LibrarySubscription::create([
            'user_id' => $user->id, 'every' => $every, 'amount' => $amount, 'first_amount' => $first, 'currency' => $currency,
            'subscription' => $made['id'], 'live' => $this->paypal->live(), 'status' => 'pending',
        ]);

        return $made['url'];
    }

    /** Asks PayPal how it stands. */
    public function check(LibrarySubscription $one): void
    {
        if (! $this->paypal->configured() || $one->live !== $this->paypal->live()) {
            return;
        }

        $lock = Cache::lock('library:'.$one->id, 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $one->refresh();
            $one->timestamps = false;
            $one->update(['checked_at' => now()]);
            $one->timestamps = true;
            $this->read($one);
        } catch (Throwable $e) {
            report($e);
        } finally {
            $lock->release();
        }
    }

    private function read(LibrarySubscription $one): void
    {
        $answer = $this->paypal->subscription($one->subscription);
        $theirs = $answer['status'] ?? null;

        if (in_array($theirs, [null, 'APPROVAL_PENDING'], true)) {
            return;
        }

        $paid = $this->lastPaid($one);
        $until = $paid ? $this->through($one, $paid) : $one->paid_until;
        $ended = in_array($theirs, ['CANCELLED', 'EXPIRED'], true);
        $first = $one->status === 'pending' && $paid !== null;

        // Called off here, or nobody left to charge, or a second one that should never have been.
        $double = $one->status === 'pending' && $one->user_id !== null
            && LibrarySubscription::where('user_id', $one->user_id)->where('status', 'active')->whereKeyNot($one->id)->exists();

        if ($ended || $one->stop || $one->user_id === null || $double) {
            if (! $ended) {
                $this->paypal->cancelSubscription($one->subscription, __('Stopped by the site'));
            }

            $one->update(['status' => 'ended', 'paid_until' => $until, 'next_at' => null, 'missed_at' => null]);

            if ($double && $paid) {
                $this->tellStaff($one, fn () => __('A video library subscription may have been paid twice'));
            }

            return;
        }

        $billing = $answer['billing_info'] ?? [];
        $missed = $theirs === 'SUSPENDED' || ($billing['failed_payments_count'] ?? 0) > 0 || (float) ($billing['outstanding_balance']['value'] ?? 0) > 0;
        $newly = $missed && $one->missed_at === null;

        $one->update([
            'status' => $paid || $one->status === 'active' ? 'active' : 'pending', 'paid_until' => $until,
            'next_at' => $billing['next_billing_time'] ?? null, 'missed_at' => $missed ? ($one->missed_at ?? now()) : null,
        ]);

        if ($first) {
            $this->tellStaff($one, fn () => __('Someone subscribed to the video library'));
        }

        if ($newly) {
            $this->tellStaff($one, fn () => __('A payment was missed'));
            $this->notifier->send([$one->user], fn () => __('A payment was missed'),
                fn () => __('PayPal could not take a payment for “:what”. Please check the card or account you pay with in PayPal.', ['what' => __('Video library')]),
                url('/account'));
        }
    }

    /** When money last arrived. PayPal is only asked for the last year and a bit. */
    private function lastPaid(LibrarySubscription $one): ?Carbon
    {
        $from = max($one->created_at->copy()->subDay(), now()->subMonthsNoOverflow(13));

        $all = $this->paypal->transactions($one->subscription, $from, now());

        if ($one->live) {
            \App\Services\Money\Received::keep('library', $one->id, $one->user_id, null, $one->currency, $all);
        }

        return collect($all)
            ->filter(fn (array $made) => ($made['status'] ?? null) === 'COMPLETED' && isset($made['time'])
                && Money::keep($made['amount_with_breakdown']['gross_amount']['value'] ?? 0, $one->currency) >= min($one->amount, $one->first_amount ?? $one->amount))
            ->map(fn (array $made) => Carbon::parse($made['time']))->max();
    }

    private function through(LibrarySubscription $one, Carbon $paid): Carbon
    {
        return ($one->every === 'year' ? $paid->copy()->addYearNoOverflow() : $paid->copy()->addMonthNoOverflow())->addDays(self::GRACE);
    }

    /** Takes no more; what was paid for stays open. False when PayPal would not do it just now. */
    public function stop(LibrarySubscription $one): bool
    {
        if ($one->status === 'ended') {
            return true;
        }

        $one->update(['stop' => true]);

        try {
            $this->paypal->cancelSubscription($one->subscription, __('Stopped by the site'));
        } catch (Throwable $e) {
            // Ended already, or not yet agreed to: the next look settles which.
            $this->check($one);

            if ($one->fresh()->status === 'active') {
                report($e);

                return false;
            }

            return true;
        }

        // A renewal not yet looked at is still theirs.
        $until = rescue(fn () => ($paid = $this->lastPaid($one)) ? $this->through($one, $paid) : null) ?? $one->paid_until;
        $one->update(['status' => 'ended', 'paid_until' => $until, 'next_at' => null, 'missed_at' => null]);

        return true;
    }

    /** What they have just bought includes the library, so they are not charged for it as well. */
    public function covered(int $user): void
    {
        // One not yet paid for the first time would otherwise start charging later.
        $stopped = LibrarySubscription::where('user_id', $user)->whereIn('status', ['active', 'pending'])->get()
            ->filter(fn (LibrarySubscription $one) => $one->status === 'active' ? $this->stop($one) : ! $this->stop($one));
        $person = User::find($user);

        if ($person && $stopped->isNotEmpty()) {
            $this->notifier->send([$person], fn () => __('Your library subscription has stopped'),
                fn () => __('What you now have includes the video library, so you will not be charged for it any more.'), url('/library'));
        }
    }

    /** A few at a time, as visits come in: no scheduled task is needed on the host. */
    public function sweep(): void
    {
        if (! $this->paypal->configured()) {
            return;
        }

        $due = fn (string $status, $before) => LibrarySubscription::where('status', $status)->where('live', $this->paypal->live())
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', $before))
            ->orderByRaw('checked_at is not null, checked_at')->limit(5);

        $due('pending', now()->subMinutes(5))->where('created_at', '>', now()->subDays(30))->get()->each(fn (LibrarySubscription $one) => $this->check($one));
        // PayPal may collect a first payment much later; older ones are looked at once a day.
        $due('pending', now()->subDay())->whereBetween('created_at', [now()->subDays(400), now()->subDays(30)])->get()->each(fn (LibrarySubscription $one) => $this->check($one));
        $due('active', now()->subHours(6))->get()->each(fn (LibrarySubscription $one) => $this->check($one));
    }

    private function tellStaff(LibrarySubscription $one, \Closure $title): void
    {
        [$people, $addresses] = Told::who('payments', User::where('role', '!=', 'member')->get()->filter(fn (User $staff) => Gate::forUser($staff)->allows('money')));

        $this->notifier->send(
            $people,
            $title,
            fn () => ($one->user?->name ?? __('Someone whose account is gone')).' — '.$one->terms(),
            url('/admin/subscriptions'), $addresses, 'payments'
        );
    }
}
