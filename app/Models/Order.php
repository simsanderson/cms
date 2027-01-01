<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Something bought. It waits to be paid, may be held by PayPal, is paid, then sent; or it is
 * cancelled.
 */
class Order extends Model
{
    protected $fillable = [
        'token', 'user_id', 'name', 'email', 'phone', 'address', 'language', 'status', 'currency', 'subtotal', 'shipping',
        'shipping_name', 'total', 'paypal_order', 'capture', 'live', 'stock_taken', 'tracking', 'paid_at', 'sent_at', 'tax', 'tax_name', 'discount', 'code', 'untold_since', 'checked_at', 'money_back', 'old_number', 'gift_code', 'gift_amount', 'gift_taken',
    ];

    protected $casts = [
        'address' => 'array', 'subtotal' => 'integer', 'shipping' => 'integer', 'total' => 'integer', 'tax' => 'integer', 'discount' => 'integer', 'untold_since' => 'datetime',
        'live' => 'boolean', 'stock_taken' => 'boolean', 'gift_amount' => 'integer', 'gift_taken' => 'boolean', 'paid_at' => 'datetime', 'sent_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Numbers brought from an old shop are not given out again.
        static::creating(function (Order $order) {
            if ($order->old_number !== null || $order->id !== null) {
                return;
            }

            $highest = (int) static::query()->whereNotNull('old_number')->selectRaw('max(old_number + 0) as highest')->value('highest');

            if ($highest >= 1001 + (int) static::query()->max('id')) {
                $order->id = $highest - 999;
            }
        });
        // However it came to be paid or cancelled, what it enrolled them in follows.
        static::updated(function (Order $order) {
            if ($order->wasChanged('status')) {
                app(\App\Services\Enrollment::class)->follow($order);
                app(\App\Services\Tuition::class)->post($order);

                if (in_array($order->status, ['paid', 'sent'], true)) {
                    app(\App\Services\GiftCards::class)->issue($order);
                } elseif ($order->status === 'cancelled') {
                    app(\App\Services\GiftCards::class)->cancelled($order);
                }

                if ($order->status === 'cancelled' && $order->plan) {
                    app(\App\Services\PaymentPlans::class)->stop($order->plan);
                }
            }
        });
    }

    /** Leaves out PayPal test orders: nothing real may be sent for them. */
    public function scopeReal(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->whereNull('paypal_order')->orWhere('live', true));
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    /** The set payments it is being paid by, if it is. */
    public function plan(): HasOne
    {
        return $this->hasOne(PaymentPlan::class);
    }

    /** What the buyer and staff call it. */
    public function number(): string
    {
        return $this->old_number ?? (string) (1000 + $this->id);
    }

    public function money(int $kept): string
    {
        return Money::show($kept, $this->currency);
    }

    /** The tax on what is taxable in it, and on sending where that is taxed, for this address. */
    public function taxWith(int $shipping): int
    {
        $rate = \App\Support\Tax::rate($this->address);
        $goods = (int) $this->items->where('taxable', true)->sum(fn (OrderItem $item) => $item->price * $item->quantity - $item->discount);

        return \App\Support\Tax::on($goods + (\App\Support\Tax::onShipping() ? $shipping : 0), $rate);
    }

    /** A course, program or membership, not goods. */
    public function enrolls(): bool
    {
        return $this->items->contains(fn (OrderItem $item) => in_array($item->kind, ['course', 'program', 'membership'], true));
    }

    /** A payment on a student's account. */
    public function tuition(): bool
    {
        return $this->items->contains('kind', 'tuition');
    }

    public function shipped(): bool
    {
        return $this->items->contains('kind', 'physical');
    }

    /** Whether the files bought may be had. */
    public function open(): bool
    {
        return in_array($this->status, ['paid', 'sent'], true);
    }

    public function statusLabel(): string
    {
        // In by its first payment, with more to come or owed.
        if ($this->status === 'paid' && $this->plan && $this->plan->paid > 0 && $this->plan->status !== 'done') {
            return __(':paid of :count payments made', ['paid' => $this->plan->paid, 'count' => $this->plan->count]);
        }

        return match ($this->status) {
            'waiting' => __('Waiting for payment'),
            'held' => __('Held by PayPal'),
            'paid' => __('Paid'),
            'sent' => __('Sent'),
            default => __('Cancelled'),
        };
    }

    /**
     * Records what PayPal says about it. Paid only if it took the amount asked, in the currency
     * asked.
     */
    public function settle(array $paypal): bool
    {
        $capture = $paypal['purchase_units'][0]['payments']['captures'][0] ?? null;

        if (! $capture || ! in_array($this->status, ['waiting', 'held'], true)
            || ($capture['amount']['currency_code'] ?? null) !== $this->currency
            || Money::keep($capture['amount']['value'] ?? 0, $this->currency) !== $this->total) {
            return false;
        }

        $status = match ($capture['status'] ?? null) {
            'COMPLETED' => 'paid',
            'PENDING' => 'held',
            default => null,
        };

        if (! $status) {
            return false;
        }

        $this->update(['status' => $status, 'capture' => $capture['id'] ?? null, 'paid_at' => $status === 'paid' ? now() : null]);

        return true;
    }
}
