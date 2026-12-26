<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RemoteCall extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['connected_site_id', 'site_name', 'actor', 'method', 'path', 'status'];
}
