<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A student's place in a class, or in the line for one. */
class Registration extends Model
{
    protected $table = 'academy_registrations';

    protected $fillable = ['class_id', 'user_id', 'status', 'enrollment_id', 'queued_at'];

    protected $casts = ['queued_at' => 'datetime', 'class_id' => 'integer', 'user_id' => 'integer', 'enrollment_id' => 'integer'];

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'registered' => __('Registered'),
            'waiting' => __('On the waiting list'),
            default => __('Dropped'),
        };
    }
}
