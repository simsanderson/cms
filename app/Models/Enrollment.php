<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person let into one course, program or membership, perhaps for a set time. */
class Enrollment extends Model
{
    protected $fillable = ['user_id', 'course_id', 'program_id', 'member_level_id', 'order_id', 'ends_at', 'ended_at'];

    protected $casts = ['ends_at' => 'datetime', 'ended_at' => 'datetime', 'course_id' => 'integer', 'program_id' => 'integer', 'member_level_id' => 'integer'];

    public function scopeRunning(Builder $query): void
    {
        $query->whereNull('ended_at')->where(fn (Builder $query) => $query->whereNull('ends_at')->orWhere('ends_at', '>', now()));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class);
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function memberLevel(): BelongsTo
    {
        return $this->belongsTo(MemberLevel::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
