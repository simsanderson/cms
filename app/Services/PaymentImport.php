<?php

namespace App\Services;

use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Brings what was paid for memberships on an old site, from Paid Memberships Pro's export of its
 * orders, as past orders. Card details and the payment company's numbers are not kept. Nothing is
 * enrolled by them, and nobody is sent anything.
 */
class PaymentImport
{
    /** What they call a payment that was taken, or taken and given back. Anything else never was one. */
    private const STATUSES = ['success' => 'paid', 'cancelled' => 'paid', 'refunded' => 'cancelled'];

    /** @return array{added: int, had: int, unpaid: int} */
    public function run(string $path, string $zone = 'UTC'): array
    {
        $file = @fopen($path, 'r');
        $headings = $file ? array_map(fn ($heading) => mb_strtolower(trim((string) $heading, "\u{FEFF}\" \t")), fgetcsv($file, escape: '') ?: []) : [];

        if (! in_array('total', $headings, true) || ! in_array('timestamp', $headings, true)) {
            throw new RuntimeException(__('The export could not be read: :name', ['name' => basename($path)]));
        }

        $done = ['added' => 0, 'had' => 0, 'unpaid' => 0];
        $users = User::pluck('id', 'email')->mapWithKeys(fn (int $id, string $email) => [mb_strtolower($email) => $id]);

        while (($values = fgetcsv($file, escape: '')) !== false) {
            $row = array_combine($headings, array_pad(array_slice($values, 0, count($headings)), count($headings), ''));
            $row = array_map(fn ($value) => trim((string) $value), $row);
            $number = ($row['id'] ?? '') ?: ($row['code'] ?? '');
            $status = self::STATUSES[mb_strtolower($row['status'] ?? '')] ?? null;

            if ($number === '') {
                continue;
            }

            // A try that failed, or a free joining, is no payment.
            if (! $status || (float) $row['total'] <= 0 || in_array(mb_strtolower($row['gateway_environment'] ?? ''), ['sandbox', 'beta'], true)) {
                $done['unpaid']++;

                continue;
            }

            $old = 'P'.$number;

            if ($there = Order::where('old_number', $old)->first()) {
                // Given back since it was brought.
                if ($status === 'cancelled' && $there->status === 'paid') {
                    $there->forceFill(['status' => 'cancelled', 'money_back' => 'all'])->saveQuietly();
                }

                $done['had']++;

                continue;
            }

            // Brought once and deleted here since.
            if (ImportKeys::get('payment', $number)) {
                $done['had']++;

                continue;
            }

            DB::transaction(fn () => $this->order($row, $old, $status, $users, $zone));
            $done['added']++;
        }

        fclose($file);

        return $done;
    }

    private function order(array $row, string $old, string $status, \Illuminate\Support\Collection $users, string $zone): void
    {
        $email = mb_strtolower($row['user_email'] ?? '');
        $user = $users[$email] ?? (isset($row['user_id']) ? ImportKeys::get('person', $row['user_id']) ?? ImportKeys::get('member', $row['user_id']) : null);
        $name = trim(($row['first_name'] ?? '').' '.($row['last_name'] ?? '')) ?: ($row['billing_name'] ?? '') ?: ($row['user_login'] ?? '') ?: '—';
        $at = Carbon::parse($row['timestamp'] ?: 'now', $zone)->setTimezone(config('app.timezone'));
        $total = Money::keep((float) $row['total']);
        $tax = Money::keep((float) ($row['tax'] ?? 0));
        $off = Money::keep((float) ($row['couponamount'] ?? 0));
        $title = Str::limit(($row['level_name'] ?? '') ?: __('Membership'), 250, '');

        $order = new Order;
        $order->timestamps = false;
        $order->forceFill([
            'old_number' => $old, 'token' => Str::random(40), 'user_id' => $user && User::whereKey($user)->exists() ? $user : null,
            'name' => Str::limit($name, 150, ''), 'email' => $email, 'address' => [], 'language' => 'en',
            'status' => $status, 'currency' => 'USD', 'subtotal' => max(0, $total - $tax + $off), 'discount' => $off,
            'code' => Str::limit(mb_strtoupper($row['discount_code'] ?? ''), 40, '') ?: null,
            'shipping' => 0, 'tax' => $tax, 'total' => $total, 'money_back' => $status === 'cancelled' ? 'all' : null,
            'stock_taken' => true, 'live' => false, 'paid_at' => $at, 'created_at' => $at, 'updated_at' => $at,
        ])->save();

        $order->items()->create(['title' => $title, 'kind' => 'membership', 'price' => max(0, $total - $tax + $off), 'discount' => $off, 'quantity' => 1, 'taxable' => $tax > 0]);
        ImportKeys::put('payment', $row['id'] ?: $row['code'], $order->id);
    }
}
