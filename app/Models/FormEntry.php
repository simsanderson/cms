<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['answers', 'payment', 'order_id'];

    protected $casts = ['answers' => 'array', 'read_at' => 'datetime', 'payment' => 'array', 'checked_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleted(fn (FormEntry $entry) => \App\Support\Uploads::forget($entry->answers));
    }

    public function form(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Form::class);
    }

    /**
     * Records what PayPal says about an order. Paid only if it took the amount asked, in the
     * currency asked.
     */
    public function settle(array $order): bool
    {
        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;

        if (! $capture
            || ($capture['amount']['currency_code'] ?? null) !== $this->payment['currency']
            || (float) ($capture['amount']['value'] ?? 0) !== (float) $this->payment['amount']) {
            return false;
        }

        $status = match ($capture['status'] ?? null) {
            'COMPLETED' => 'paid',
            'PENDING' => 'pending',
            default => null,
        };

        if (! $status) {
            // Held before and refused now: it must not go on reading as on its way.
            if (($this->payment['status'] ?? null) === 'pending' && in_array($capture['status'] ?? null, ['DECLINED', 'FAILED'], true)) {
                $this->update(['payment' => ['status' => 'failed'] + $this->payment]);
            }

            return false;
        }

        $this->update(['payment' => ['status' => $status, 'capture' => $capture['id'] ?? null] + $this->payment]);

        return true;
    }

    /** 'every month' or 'every year', for one PayPal takes again; null for a payment made once. */
    public function every(): ?string
    {
        return match ($this->payment['every'] ?? null) {
            'month' => __('every month'),
            'year' => __('every year'),
            default => null,
        };
    }

    public function paymentLabel(): ?string
    {
        if ($this->recurring === 'ended') {
            return __('Stopped');
        }

        if (! empty($this->payment['missed'])) {
            return __('A payment was missed');
        }

        return match ($this->payment['status'] ?? null) {
            null => null,
            'paid' => __('Paid'),
            'later' => __('To be paid later'),
            'pending' => __('Held by PayPal'),
            'failed' => __('Refused'),
            default => __('Not paid'),
        };
    }
}
