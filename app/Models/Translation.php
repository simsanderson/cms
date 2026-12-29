<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Translation extends Model
{
    protected $fillable = ['locale', 'key_hash', 'key', 'value', 'source_hash'];

    protected static function booted(): void
    {
        $fresh = function () {
            app('translation.loader')->forget();
            app('translator')->setLoaded([]);
        };
        static::saved($fresh);
        static::deleted($fresh);
    }

    /** Saving an empty value removes the site's wording, so the language file shows again. */
    public static function put(string $locale, string $key, ?string $value, ?string $english = null): void
    {
        $where = ['locale' => $locale, 'key_hash' => sha1($key)];

        // Some framework pages print wording as it is, so none of it may be a tag unless the English is.
        if ($value !== null && preg_match('~<[a-z!/?]~i', $value) && ! preg_match('~<[a-z!/?]~i', $key.$english)) {
            $value = str_replace(['<', '>'], ['‹', '›'], $value);
        }

        blank($value)
            // One at a time, so that each removal is seen.
            ? static::where($where)->get()->each->delete()
            : static::updateOrCreate($where, ['key' => $key, 'value' => $value, 'source_hash' => $english === null ? null : sha1($english)]);
    }
}
