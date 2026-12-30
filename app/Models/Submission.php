<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One thing handed in: waiting to be marked, passed, or to be done again. */
class Submission extends Model
{
    protected $fillable = ['work_id', 'user_id', 'text', 'answers', 'file', 'file_name', 'status', 'score', 'comment', 'marked_by', 'marked_at'];

    protected $casts = ['answers' => 'array', 'score' => 'integer', 'marked_at' => 'datetime'];

    protected static function booted(): void
    {
        // Marked by itself or by staff, a pass may be the last thing a program was waiting for.
        static::saved(function (Submission $one) {
            if ($one->status === 'passed') {
                app(\App\Services\Progress::class)->finish($one->work->course, $one->user_id);
            }
        });
    }

    public function work(): BelongsTo
    {
        return $this->belongsTo(Work::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'waiting' => __('Waiting to be graded'),
            'passed' => __('Passed'),
            default => $this->work->kind === 'test' ? __('Not passed') : __('Needs more work'),
        };
    }
}
