<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Translation extends Model
{
    protected $fillable = ['locale', 'key_hash', 'key', 'value', 'source_hash'];

    /** Saving an empty value removes the site's wording, so the language file shows again. */
    public static function put(string $locale, string $key, ?string $value, ?string $english = null): void
    {
        $where = ['locale' => $locale, 'key_hash' => sha1($key)];

        blank($value)
            ? static::where($where)->delete()
            : static::updateOrCreate($where, ['key' => $key, 'value' => $value, 'source_hash' => $english === null ? null : sha1($english)]);

        app('translation.loader')->forget();
        app('translator')->setLoaded([]);
    }
}
