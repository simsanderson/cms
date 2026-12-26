<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteGrant extends Model
{
    protected $fillable = ['user_id', 'all_sites', 'circle_id', 'connected_site_id'];

    protected $casts = ['all_sites' => 'boolean'];
}
