<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One person asking to be let into one course or program: waiting, approved or declined. */
class Application extends Model
{
    protected $fillable = ['user_id', 'course_id', 'program_id', 'note', 'status', 'decided_by', 'decided_at'];

    protected $casts = ['decided_at' => 'datetime', 'course_id' => 'integer', 'program_id' => 'integer'];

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

    public function what(): Course|Program
    {
        return $this->course ?? $this->program;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'waiting' => __('Waiting for an answer'),
            'approved' => __('Approved'),
            default => __('Not approved'),
        };
    }
}
