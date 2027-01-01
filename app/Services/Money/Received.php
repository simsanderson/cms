<?php

namespace App\Services\Money;

use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Keeps each payment PayPal reports on something paid again and again, once. */
class Received
{
    /** @param  array<int, array<string, mixed>>  $transactions  as PayPal lists them */
    public static function keep(string $kind, int $source, ?int $user, ?string $email, string $currency, array $transactions): void
    {
        foreach ($transactions as $made) {
            if (($made['status'] ?? null) !== 'COMPLETED' || ! isset($made['id'], $made['time'])) {
                continue;
            }

            DB::table('money_received')->insertOrIgnore([
                'external_id' => $made['id'], 'kind' => $kind, 'source_id' => $source, 'user_id' => $user,
                'email' => $email === null ? null : mb_strtolower($email), 'currency' => $currency,
                'amount' => Money::keep($made['amount_with_breakdown']['gross_amount']['value'] ?? 0, $currency),
                'received_at' => Carbon::parse($made['time']),
            ]);
        }
    }
}
