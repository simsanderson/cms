<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FormEntry extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['answers'];

    protected $casts = ['answers' => 'array', 'read_at' => 'datetime'];
}
