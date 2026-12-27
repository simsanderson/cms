<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A part of the design as it was published, or as it waits to be. */
class DesignVersion extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['piece', 'draft', 'data', 'user_id'];

    protected $casts = ['data' => 'array', 'draft' => 'boolean'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
