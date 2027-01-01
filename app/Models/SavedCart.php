<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What someone signed in has picked out and not yet bought. */
class SavedCart extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'items', 'changed_at', 'reminded_at'];

    protected $casts = ['items' => 'array', 'changed_at' => 'datetime', 'reminded_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
