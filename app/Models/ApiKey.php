<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ApiKey extends Model
{
    protected $fillable = ['user_id', 'name', 'key_hash', 'last_used_at'];

    protected $casts = ['last_used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function hash(string $key): string
    {
        return hash('sha256', $key);
    }

    /** Makes a key, which is returned this once and never readable again. */
    public static function issue(User $user, string $name): string
    {
        $key = 'cms_'.Str::random(48);
        self::create(['user_id' => $user->id, 'name' => $name, 'key_hash' => self::hash($key)]);

        return $key;
    }
}
