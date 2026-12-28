<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What staff record about one student in one program. */
class ProgramStudent extends Model
{
    protected $fillable = ['program_id', 'user_id', 'finished_at', 'skip'];

    protected $casts = ['finished_at' => 'datetime', 'skip' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
