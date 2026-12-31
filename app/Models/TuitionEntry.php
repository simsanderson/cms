<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One line of a student's account: a charge adds to what is owed; a payment or credit takes from it. */
class TuitionEntry extends Model
{
    protected $fillable = ['user_id', 'term_id', 'kind', 'source', 'description', 'amount', 'method', 'by_id'];

    protected $casts = ['user_id' => 'integer', 'term_id' => 'integer', 'amount' => 'integer'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** @return array<string, string> how money can be handed to staff */
    public static function methods(): array
    {
        return ['cash' => __('Cash'), 'check' => __('Check'), 'card' => __('Card'), 'other' => __('Other')];
    }

    public function kindLabel(): string
    {
        return match ($this->kind) {
            'payment' => __('Payment'),
            'credit' => __('Credit'),
            default => __('Charge'),
        };
    }
}
