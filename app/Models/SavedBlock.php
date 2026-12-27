<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A block, or a page's worth of them, kept to use again. Using one makes a copy. */
class SavedBlock extends Model
{
    protected $fillable = ['name', 'kind', 'blocks'];

    protected $casts = ['blocks' => 'array'];
}
