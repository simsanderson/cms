<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PairingCode extends Model
{
    public $timestamps = false;

    protected $fillable = ['code_hash', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime'];
}
