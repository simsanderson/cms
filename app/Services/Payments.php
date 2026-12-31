<?php

namespace App\Services;

use App\Support\Money;
use App\Models\Order;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Finds out from PayPal what became of money when this site does not know: an answer that was
 * lost, a payment PayPal is holding, or one given back in PayPal itself.
 */
class Payments
{
    /** How long after payment a return of the money is still looked for. PayPal allows refunds this long. */
    private const DAYS = 180;

    public function __construct(private PayPal $paypal, private Orders $orders) {}

    /** A payment was started and nobody knows how it ended. */
    public static function unconfirmed(Order $order): bool
    {
        return $order->status === 'waiting' && $order->stock_taken && $order->paypal_order !== null;
    }

    /**
     * @return string 'paid', 'held', 'released' (no money moved, so it can be paid again),
     *                'returned', 'part' or 'unknown'
     */
    public function check(Order $order): string
    {
        // Orders made with the test keys cannot be asked about with the live ones, or the other way.
        if (! $this->paypal->configured() || $order->paypal_order === null || $order->live !== $this->paypal->live()) {
            return 'unknown';
        }

        $lock = Cache::lock('order:'.$order->id, 60);

        if (! $lock->get()) {
            return 'unknown';
        }

        try {
            $order->refresh()->load('items');
            $order->forceFill(['checked_at' => now()])->saveQuietly();

            return match ($order->status) {
                'waiting', 'held' => $this->arrived($order),
                'paid', 'sent' => $this->returned($order),
                default => 'unknown',
            };
        } catch (Throwable $e) {
            report($e);

            return 'unknown';
        } finally {
            $lock->release();
        }
    }

    /** Whether money from this order can be sent back from here: taken in one payment, with the keys now in use. */
    public function refundable(Order $order): int
    {
        $taken = $order->capture !== null && $order->money_back !== 'all' && $order->status !== 'held' && $order->status !== 'waiting'
            && $this->paypal->configured() && $order->live === $this->paypal->live();

        return $taken ? max(0, $order->total - $order->refunded) : 0;
    }

    /** @return string|null what went wrong, to tell whoever asked; null when PayPal has sent it back */
    public function refund(Order $order, int $amount): ?string
    {
        $lock = Cache::lock('order:'.$order->id, 60);

        if (! $lock->get()) {
            return __('A payment is being taken. Try again in a minute.');
        }

        try {
            $order->refresh()->load('items');
            $left = $this->refundable($order);

            if ($amount < 1 || $amount > $left) {
                return __('Give an amount up to :amount.', ['amount' => $order->money($left)]);
            }

            try {
                // The same request again, such as after a lost answer, is not paid twice.
                $answer = $this->paypal->refund($order->capture, Money::typed($amount, $order->currency), $order->currency, "refund-{$order->id}-{$order->refunded}-{$amount}");
            } catch (Throwable $e) {
                report($e);

                return __('PayPal did not confirm the refund. Look at the payment in PayPal before trying again.');
            }

            if (! in_array($answer['status'] ?? null, ['COMPLETED', 'PENDING'], true)) {
                return __('PayPal did not make the refund.');
            }

            $all = $amount === $left;
            $order->forceFill(['refunded' => $order->refunded + $amount, 'money_back' => $all ? 'all' : 'part']);

            if ($all && in_array($order->status, ['paid', 'sent'], true)) {
                if ($order->status === 'paid') {
                    $this->orders->giveStockBack($order);
                }

                $order->forceFill(['status' => 'cancelled'])->save();
                $this->orders->cancelled($order);
            } else {
                $order->save();
                $this->orders->refunded($order, $amount);
            }

            // What a student has paid follows what they still have paid.
            app(Tuition::class)->post($order);

            return null;
        } finally {
            $lock->release();
        }
    }

    private function arrived(Order $order): string
    {
        $answer = $this->paypal->order($order->paypal_order);
        $capture = $answer['purchase_units'][0]['payments']['captures'][0] ?? null;
        $status = $capture['status'] ?? null;

        if (in_array($status, ['COMPLETED', 'PENDING'], true)) {
            $was = $order->status;

            if (! $order->settle($answer)) {
                return 'unknown';
            }

            // Told once: when it is first known to be held, and again when it clears.
            if ($was === 'waiting' || $order->status === 'paid') {
                $this->orders->takeStock($order);
                $this->orders->paid($order);
            }

            return $order->status;
        }

        // PayPal says it will not be had: nothing was taken, or it was refused.
        if ($capture === null && isset($answer['status']) && $order->status === 'waiting' && $order->stock_taken || in_array($status, ['DECLINED', 'FAILED'], true)) {
            $this->orders->giveStockBack($order);

            if ($order->status === 'held') {
                $order->update(['status' => 'cancelled']);
                $this->orders->cancelled($order);
            } else {
                $order->update(['paypal_order' => null]);
            }

            return 'released';
        }

        return 'unknown';
    }

    private function returned(Order $order): string
    {
        if ($order->capture === null) {
            return 'unknown';
        }

        $status = $this->paypal->captured($order->capture)['status'] ?? null;

        if (in_array($status, ['REFUNDED', 'REVERSED'], true)) {
            // Goods not yet sent go back on the shelf; the files bought close with the order.
            if ($order->status === 'paid') {
                $this->orders->giveStockBack($order);
            }

            $order->forceFill(['status' => 'cancelled', 'money_back' => 'all'])->save();
            $this->orders->cancelled($order);

            return 'returned';
        }

        if ($status === 'PARTIALLY_REFUNDED') {
            if ($order->money_back === null) {
                $order->forceFill(['money_back' => 'part'])->save();
                $this->orders->partReturned($order);
            }

            return 'part';
        }

        return $status === 'COMPLETED' ? 'paid' : 'unknown';
    }

    /** Looks into what is open, a few at a time, without needing a scheduled task on the host. */
    public function sweep(): void
    {
        if (! $this->paypal->configured()) {
            return;
        }

        $live = $this->paypal->live();
        $open = fn () => Order::whereNotNull('paypal_order')->where('live', $live)->orderByRaw('checked_at is not null, checked_at')->limit(5);

        $open()->where(fn ($query) => $query->where('status', 'held')
            // Left a moment, so an answer on its way is not asked for twice.
            ->orWhere(fn ($query) => $query->where('status', 'waiting')->where('stock_taken', true)->where('updated_at', '<', now()->subMinutes(2))))
            ->get()->each(fn (Order $order) => $this->check($order));

        $open()->whereIn('status', ['paid', 'sent'])->whereNotNull('capture')->where('paid_at', '>', now()->subDays(self::DAYS))
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', now()->subDay()))
            ->get()->each(fn (Order $order) => $this->check($order));
    }
}
