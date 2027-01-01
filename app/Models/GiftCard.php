<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money paid ahead, spent in the store by giving its code. */
class GiftCard extends Model
{
    protected $fillable = ['code', 'amount', 'balance', 'currency', 'order_id', 'email', 'void'];

    protected $casts = ['amount' => 'integer', 'balance' => 'integer', 'void' => 'boolean'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** A code no one can guess, without the letters and figures that are mistaken for each other. */
    public static function newCode(): string
    {
        $letters = '23456789ABCDEFGHJKMNPQRSTUVWXYZ';
        $code = '';

        for ($i = 0; $i < 16; $i++) {
            $code .= ($i && $i % 4 === 0 ? '-' : '').$letters[random_int(0, strlen($letters) - 1)];
        }

        return $code;
    }

    /** One that still has money on it, in the currency asked. Spaces and case do not matter. */
    public static function usable(?string $code, string $currency): ?self
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));

        if (strlen($code) !== 16) {
            return null;
        }

        return self::where('code', implode('-', str_split($code, 4)))->where('currency', $currency)->where('void', false)->where('balance', '>', 0)->first();
    }
}
