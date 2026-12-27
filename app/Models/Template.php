<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** How this site lays out one kind of page, where it differs from the built-in way. */
class Template extends Model
{
    protected $fillable = ['type', 'blocks'];

    protected $casts = ['blocks' => 'array'];
}
