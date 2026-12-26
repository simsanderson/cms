<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/** Site settings edited in the admin. Values are stored encrypted, since some are passwords. */
class Setting extends Model
{
    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    /** @return array<string, mixed> */
    public static function group(string $key): array
    {
        $value = static::find($key)?->value;

        return $value ? json_decode(Crypt::decryptString($value), true) : [];
    }

    /** @param array<string, mixed> $values */
    public static function saveGroup(string $key, array $values): void
    {
        static::updateOrCreate(['key' => $key], ['value' => Crypt::encryptString(json_encode($values))]);
    }
}
