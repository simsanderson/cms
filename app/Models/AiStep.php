<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One record or file as it was before the AI touched it, and as the AI left it. */
class AiStep extends Model
{
    public $timestamps = false;

    protected $fillable = ['type', 'target', 'target_key', 'before', 'after', 'undone_at'];

    protected $casts = ['undone_at' => 'datetime'];
}
