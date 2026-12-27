<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A page or post as it was after one save. */
class Revision extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['data', 'user_id'];

    protected $casts = ['data' => 'array'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
