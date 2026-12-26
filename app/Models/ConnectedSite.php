<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConnectedSite extends Model
{
    protected $fillable = ['name', 'url', 'outbound_token', 'inbound_token_hash', 'last_seen_at'];

    protected $hidden = ['outbound_token', 'inbound_token_hash'];

    protected $casts = ['outbound_token' => 'encrypted', 'last_seen_at' => 'datetime'];

    public function circles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Circle::class);
    }
}
