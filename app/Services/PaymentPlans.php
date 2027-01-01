<?php

namespace App\Services;

use App\Support\Told;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\PaymentPlan;
use App\Models\Program;
use App\Models\Setting;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/**
 * A program paid for in set monthly payments. PayPal takes each one; this site asks it what has
 * arrived. A missed payment locks nothing: staff and the student are told, and staff decide.
 */
class PaymentPlans
{
    public function __construct(private PayPal $paypal, private Orders $orders, private Notifier $notifier) {}

    /**
     * The set payments this order could be paid by. A discount on it comes off each one alike.
     *
     * @return array{count: int, amount: int}|null
     */
    public function offer(Order $order): ?array
    {
        if ($order->tuition()) {
            $count = (int) (Setting::group('academy')['parts'] ?? 0);

            // Each payment is rounded up, so the last never leaves a few cents owing.
            return $count > 1 && $order->total >= $count && $this->paypal->configured() ? ['count' => $count, 'amount' => (int) ceil($order->total / $count)] : null;
        }

        $item = $order->items->first(fn ($item) => $item->program_id !== null);
        $program = $item ? Program::find($item->program_id) : null;

        if (! $program?->payments || ! $program->payment_amount || $order->subtotal <= 0 || ! $this->paypal->configured()) {
            return null;
        }

        // A code may set its own number of payments; each is then the usual amount.
        $count = DiscountCode::named($order->code)?->payments;
        $amount = $count ? $program->payment_amount : (int) round($program->payment_amount * ($order->subtotal - $order->discount) / $order->subtotal);

        return $amount > 0 ? ['count' => $count ?? $program->payments, 'amount' => $amount] : null;
    }

    /** A try at set payments that was never agreed to lets go of what it set aside, so they can start again. */
    public function release(Order $order): void
    {
        if ($order->status !== 'waiting' || ! $order->stock_taken || $order->paypal_order !== null) {
            return;
        }

        $plan = PaymentPlan::where('order_id', $order->id)->first();

        if (! $plan?->subscription || in_array($this->check($plan), ['waiting', 'none'], true)) {
            app(Orders::class)->giveStockBack($order);
        }
    }

    /** Where to send the buyer to agree to the payments; null if their order page has the answer. */
    public function start(Order $order, array $offer): ?string
    {
        $plan = PaymentPlan::where('order_id', $order->id)->first();

        // One they have already agreed to must not be joined by a second.
        if ($plan?->subscription && ! in_array($this->check($plan), ['waiting', 'none'], true)) {
            return null;
        }

        // Asked for again before agreeing: the same request, so no second one is left that could be agreed to.
        if ($plan?->status === 'pending' && $plan->live === $this->paypal->live() && $plan->count === $offer['count'] && $plan->amount === $offer['amount']
            && $plan->currency === $order->currency && $url = Cache::get('plan-url:'.$plan->subscription)) {
            return $url;
        }

        $product = Cache::rememberForever('paypal-product:'.sha1((Setting::group('paypal')['client_id'] ?? '').($this->paypal->live() ? 'live' : 'test')), fn () => $this->paypal->createProduct(config('app.name')));
        $made = $this->paypal->createSubscription(
            $product, $order->items->first()->title, Money::typed($offer['amount'], $order->currency), $order->currency, $offer['count'],
            url("/order/{$order->token}/plan"), url("/order/{$order->token}"), 'plan-'.Str::uuid(),
        );

        PaymentPlan::updateOrCreate(['order_id' => $order->id], [
            'user_id' => $order->user_id, 'count' => $offer['count'], 'amount' => $offer['amount'], 'currency' => $order->currency,
            'paid' => 0, 'status' => 'pending', 'subscription' => $made['id'], 'live' => $this->paypal->live(), 'stop' => false,
            'next_at' => null, 'missed_at' => null, 'checked_at' => null,
        ]);
        Cache::put('plan-url:'.$made['id'], $made['url'], now()->addHours(3));
        // A single payment started earlier is no longer the one being made.
        $order->update(['paypal_order' => null]);

        return $made['url'];
    }

    /**
     * Asks PayPal how the payments stand.
     *
     * @return string 'waiting' (not agreed to), 'none' (nothing to ask about), 'pending', 'active',
     *                'done', 'stopped', 'cancelled' or 'unknown'
     */
    public function check(PaymentPlan $plan): string
    {
        if (! $this->paypal->configured() || $plan->subscription === null || $plan->live !== $this->paypal->live()) {
            return 'unknown';
        }

        $lock = Cache::lock('order:'.$plan->order_id, 60);

        if (! $lock->get()) {
            return 'unknown';
        }

        try {
            $plan->refresh();
            // Looking is not a change: the age of one never agreed to still counts from when it was made.
            $plan->timestamps = false;
            $plan->update(['checked_at' => now()]);
            $plan->timestamps = true;

            return $this->read($plan);
        } catch (Throwable $e) {
            report($e);

            return 'unknown';
        } finally {
            $lock->release();
        }
    }

    private function read(PaymentPlan $plan): string
    {
        $answer = $this->paypal->subscription($plan->subscription);
        $theirs = $answer['status'] ?? null;

        if (in_array($theirs, [null, 'APPROVAL_PENDING'], true)) {
            return 'waiting';
        }

        // What arrived is counted, not what PayPal tried to take.
        $made = $this->paypal->transactions($plan->subscription, $plan->created_at->subDay(), now());

        if ($plan->live) {
            \App\Services\Money\Received::keep('plan', $plan->id, $plan->user_id, null, $plan->currency, $made);
        }

        $money = collect($made)
            ->where('status', 'COMPLETED')
            ->sum(fn (array $one) => Money::keep($one['amount_with_breakdown']['gross_amount']['value'] ?? 0, $plan->currency));
        $paid = min($plan->count, intdiv($money, max(1, $plan->amount)));
        $ended = in_array($theirs, ['CANCELLED', 'EXPIRED'], true);
        $billing = $answer['billing_info'] ?? [];
        $order = Order::with('items')->find($plan->order_id);

        // Called off here, or nobody left to charge, or the order was settled another way.
        if ($plan->stop || $plan->user_id === null || $order->status === 'cancelled' || $order->capture !== null) {
            $plan->update(['paid' => $paid, 'stop' => true]);

            if ($order->capture !== null && $money > 0 && $plan->status === 'pending') {
                $this->tellStaff($plan, $order, fn () => __('Order :number may have been paid twice', ['number' => $order->number()]));
            }

            if (! $ended) {
                $this->paypal->cancelSubscription($plan->subscription, __('Stopped by the site'));
            }

            $plan->update(['status' => 'cancelled', 'missed_at' => null, 'next_at' => null]);

            return 'cancelled';
        }

        // Ended before anything was paid: it can simply be started again.
        if ($ended && $money === 0) {
            $this->orders->giveStockBack($order);
            $plan->update(['status' => 'pending', 'subscription' => null, 'missed_at' => null]);

            return 'none';
        }

        $status = match (true) {
            $paid >= $plan->count => 'done',
            $ended => 'stopped',
            $paid > 0 => 'active',
            default => 'pending',
        };
        $missed = $status !== 'done' && ($ended || $theirs === 'SUSPENDED' || ($billing['failed_payments_count'] ?? 0) > 0
            || (float) ($billing['outstanding_balance']['value'] ?? 0) > 0);
        $newly = $missed && $plan->missed_at === null;

        $plan->update([
            'paid' => $paid, 'status' => $status,
            'next_at' => $status === 'active' && isset($billing['next_billing_time']) ? $billing['next_billing_time'] : null,
            'missed_at' => $missed ? ($plan->missed_at ?? now()) : null,
        ]);

        // The first payment lets them in; the order follows.
        if ($paid > 0 && $order->status === 'waiting') {
            $this->orders->takeStock($order);
            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $this->orders->paid($order);
        }

        if ($newly) {
            $this->tellMissed($plan, $order);
        }

        return $status;
    }

    /** Takes no more. False when PayPal would not do it just now; it is tried again later. */
    public function stop(PaymentPlan $plan): bool
    {
        if (! $plan->running()) {
            return true;
        }

        $plan->update(['stop' => true]);

        try {
            $this->paypal->cancelSubscription($plan->subscription, __('Stopped by the site'));
        } catch (Throwable $e) {
            // Ended already, or not yet agreed to: the next look settles which.
            if (! in_array($this->check($plan), ['cancelled', 'waiting'], true)) {
                report($e);

                return false;
            }

            return true;
        }

        $plan->update(['status' => 'cancelled', 'missed_at' => null, 'next_at' => null]);

        return true;
    }

    /** A few at a time, as visits come in: no scheduled task is needed on the host. */
    public function sweep(): void
    {
        if (! $this->paypal->configured()) {
            return;
        }

        $due = fn (string $status) => PaymentPlan::where('status', $status)->where('live', $this->paypal->live())->whereNotNull('subscription')
            ->orderByRaw('checked_at is not null, checked_at')->limit(5);
        $since = fn ($query, $before) => $query->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', $before));

        // One never agreed to is given up on; asking to pay again looks first.
        $since($due('pending'), now()->subMinutes(5))->where('updated_at', '>', now()->subDays(30))->get()->each(fn (PaymentPlan $plan) => $this->check($plan));
        $since($due('active'), now()->subHours(6))->get()->each(fn (PaymentPlan $plan) => $this->check($plan));
    }

    private function tellMissed(PaymentPlan $plan, Order $order): void
    {
        $user = $plan->user;
        $title = $order->items->first()->title;
        $this->tellStaff($plan, $order, fn () => __('A payment was missed'));

        if ($user) {
            $this->notifier->send([$user], fn () => __('A payment was missed'),
                fn () => __('PayPal could not take a payment for “:what”. Please check the card or account you pay with in PayPal.', ['what' => $title])."\n\n".$plan->progress(),
                url("/order/{$order->token}"));
        }
    }

    private function tellStaff(PaymentPlan $plan, Order $order, \Closure $title): void
    {
        [$people, $addresses] = Told::who('payments', User::where('role', '!=', 'member')->get()->filter(fn (User $one) => Gate::forUser($one)->allows('money')));

        $this->notifier->send(
            $people,
            $title,
            fn () => $order->name.' — '.$order->items->first()->title."\n".$plan->progress(),
            url('/admin/payment-plans'), $addresses, 'payments'
        );
    }
}
