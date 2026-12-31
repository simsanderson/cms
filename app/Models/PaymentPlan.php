<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Set payments for one order. It waits for the first, runs, and is done when all are in; or
 * PayPal stops it with money still owed; or it is called off here.
 */
class PaymentPlan extends Model
{
    protected $fillable = ['order_id', 'user_id', 'count', 'amount', 'currency', 'paid', 'status', 'subscription', 'live', 'stop', 'next_at', 'missed_at', 'checked_at'];

    protected $casts = [
        'count' => 'integer', 'amount' => 'integer', 'paid' => 'integer', 'live' => 'boolean', 'stop' => 'boolean',
        'next_at' => 'datetime', 'missed_at' => 'datetime', 'checked_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Each payment that arrives goes onto a student's account, where the order is for tuition.
        static::updated(function (PaymentPlan $plan) {
            if ($plan->wasChanged('paid') && $order = $plan->order()->first()) {
                app(\App\Services\Tuition::class)->post($order);
            }
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Still charging, or about to. */
    public function running(): bool
    {
        return $this->subscription !== null && in_array($this->status, ['pending', 'active'], true);
    }

    public function money(): string
    {
        return Money::show($this->amount, $this->currency);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === 'done' => __('Paid in full'),
            $this->status === 'stopped' => __('Stopped by PayPal, money still owed'),
            $this->status === 'cancelled' => __('Payments stopped'),
            $this->missed_at !== null => __('A payment was missed'),
            $this->status === 'pending' => __('Waiting for the first payment'),
            default => __('Paying'),
        };
    }

    public function progress(): string
    {
        return __(':paid of :count payments of :amount', ['paid' => $this->paid, 'count' => $this->count, 'amount' => $this->money()]);
    }
}
