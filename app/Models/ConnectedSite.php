<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConnectedSite extends Model
{
    protected $fillable = ['name', 'url', 'outbound_token', 'inbound_token_hash', 'last_seen_at', 'may_sign_in', 'may_send_content', 'may_manage_users', 'may_see_orders', 'may_run_companion'];

    protected $hidden = ['outbound_token', 'inbound_token_hash'];

    protected $casts = ['outbound_token' => 'encrypted', 'last_seen_at' => 'datetime', 'may_sign_in' => 'boolean', 'may_send_content' => 'boolean', 'may_manage_users' => 'boolean', 'may_see_orders' => 'boolean', 'may_run_companion' => 'boolean'];

    public function circles(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Circle::class);
    }
}
