<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person paying for the video library by the month or the year. */
class LibrarySubscription extends Model
{
    protected $fillable = ['user_id', 'every', 'amount', 'first_amount', 'currency', 'subscription', 'live', 'status', 'stop', 'paid_until', 'next_at', 'missed_at', 'checked_at'];

    protected $casts = [
        'amount' => 'integer', 'first_amount' => 'integer', 'live' => 'boolean', 'stop' => 'boolean',
        'paid_until' => 'datetime', 'next_at' => 'datetime', 'missed_at' => 'datetime', 'checked_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Still charging, or agreed to and about to. */
    public function charging(): bool
    {
        return $this->status === 'active';
    }

    public function terms(): string
    {
        return $this->every === 'year'
            ? __(':price a year', ['price' => Money::show($this->amount, $this->currency)])
            : __(':price a month', ['price' => Money::show($this->amount, $this->currency)]);
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status === 'pending' => __('Waiting for the first payment'),
            $this->status === 'ended' => __('Stopped'),
            $this->missed_at !== null => __('A payment was missed'),
            default => __('Paying'),
        };
    }
}
