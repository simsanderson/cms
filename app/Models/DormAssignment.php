<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's bed for one term. */
class DormAssignment extends Model
{
    protected $fillable = ['room_id', 'term_id', 'user_id', 'bed'];

    protected $casts = ['room_id' => 'integer', 'term_id' => 'integer', 'user_id' => 'integer', 'bed' => 'integer'];

    public function room(): BelongsTo
    {
        return $this->belongsTo(DormRoom::class, 'room_id');
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
