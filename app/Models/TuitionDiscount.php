<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money off one student's tuition, for one term or every term: given by staff, or had by a code. */
class TuitionDiscount extends Model
{
    protected $fillable = ['user_id', 'term_id', 'percent', 'amount', 'reason', 'code', 'by_id'];

    protected $casts = ['user_id' => 'integer', 'term_id' => 'integer', 'percent' => 'float', 'amount' => 'integer'];

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /** "50% · Missionary family · every term" */
    public function label(): string
    {
        return implode(' · ', [
            $this->percent !== null ? ($this->percent + 0).'%' : Money::show((int) $this->amount),
            $this->reason,
            $this->term?->name ?? __('Every term'),
        ]);
    }
}
