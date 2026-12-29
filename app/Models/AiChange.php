<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One thing the AI was asked to do, and everything it changed doing it. */
class AiChange extends Model
{
    protected $fillable = ['summary', 'source', 'model', 'user_id', 'ref'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function steps()
    {
        return $this->hasMany(AiStep::class);
    }
}
