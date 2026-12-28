<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Lets a shipping service read what is to be sent. Only the hashes are kept. */
class ShopKey extends Model
{
    protected $fillable = ['name', 'key_hash', 'secret_hash', 'last_used_at'];

    protected $casts = ['last_used_at' => 'datetime'];

    /** @return array{0: self, 1: string, 2: string} the key and the secret, shown this once */
    public static function make(string $name): array
    {
        $key = 'ck_'.Str::random(40);
        $secret = 'cs_'.Str::random(40);

        return [static::create(['name' => Str::limit($name, 90, ''), 'key_hash' => hash('sha256', $key), 'secret_hash' => hash('sha256', $secret)]), $key, $secret];
    }

    public static function matching(string $key, string $secret): ?self
    {
        $found = $key === '' ? null : static::where('key_hash', hash('sha256', $key))->first();

        return $found && hash_equals($found->secret_hash, hash('sha256', $secret)) ? $found : null;
    }
}
