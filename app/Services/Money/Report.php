<?php

namespace App\Services\Money;

use App\Models\FormEntry;
use App\Models\Order;
use App\Models\TuitionEntry;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Money that arrived between two moments, one line each, from everywhere it can come from. Test
 * payments are left out, and what was refunded is taken off.
 */
class Report
{
    /** @return array<string, string> */
    public static function sources(): array
    {
        return [
            'shop' => __('Shop'), 'learning' => __('Courses and memberships'), 'tuition' => __('Tuition'), 'giftcard' => __('Gift cards'),
            'plan' => __('Set payments'), 'library' => __('Video library'), 'donations' => __('Donations'), 'form' => __('Forms'),
        ];
    }

    /** @return Collection<int, array{at: Carbon, source: string, what: string, name: string, email: string, user: ?int, amount: int, currency: string}> */
    public static function lines(Carbon $from, Carbon $to): Collection
    {
        return collect()
            ->concat(self::orders($from, $to))
            ->concat(self::repeating($from, $to))
            ->concat(self::forms($from, $to))
            ->concat(self::byHand($from, $to))
            ->sortBy('at')->values();
    }

    /** What one person donated in a year, for their records. */
    public static function donations(User $user, int $year): Collection
    {
        $from = Carbon::create($year)->startOfYear();
        $email = mb_strtolower($user->email);

        return self::lines($from, $from->copy()->endOfYear())
            ->filter(fn (array $line) => $line['source'] === 'donations' && ($line['user'] === $user->id || $line['email'] === $email))->values();
    }

    private static function line(Carbon $at, string $source, string $what, ?string $name, ?string $email, ?int $user, int $amount, string $currency): array
    {
        return ['at' => $at, 'source' => $source, 'what' => $what, 'name' => (string) $name, 'email' => mb_strtolower((string) $email), 'user' => $user, 'amount' => $amount, 'currency' => $currency];
    }

    private static function orders(Carbon $from, Carbon $to): Collection
    {
        // One paid in set payments is counted payment by payment instead.
        return Order::real()->with('items')->whereDoesntHave('plan')->whereBetween('paid_at', [$from, $to])
            ->where(fn ($query) => $query->whereNull('money_back')->orWhere('money_back', '!=', 'all'))->get()
            ->map(function (Order $order) {
                $kind = $order->items->first()?->kind;

                return self::line($order->paid_at, match ($kind) {
                    'course', 'program', 'membership' => 'learning', 'tuition' => 'tuition', 'giftcard' => 'giftcard', default => 'shop',
                }, __('Order :number', ['number' => $order->number()]), $order->name, $order->email, $order->user_id,
                    max(0, $order->total - (int) $order->refunded), $order->currency);
            })->filter(fn (array $line) => $line['amount'] > 0);
    }

    private static function repeating(Carbon $from, Carbon $to): Collection
    {
        $rows = DB::table('money_received')->whereBetween('received_at', [$from, $to])->get();
        $users = User::whereIn('id', $rows->pluck('user_id')->filter())->get()->keyBy('id');
        $entries = FormEntry::with('form')->whereIn('id', $rows->where('kind', 'form')->pluck('source_id'))->get()->keyBy('id');

        return $rows->map(function (object $row) use ($users, $entries) {
            $form = $row->kind === 'form' ? $entries->get($row->source_id)?->form : null;

            return self::line(Carbon::parse($row->received_at), $row->kind === 'form' ? (($form?->payment['type'] ?? null) === 'choose' ? 'donations' : 'form') : $row->kind,
                $form?->name ?? self::sources()[$row->kind] ?? '', $users->get($row->user_id)?->name, $row->email ?: $users->get($row->user_id)?->email,
                $row->user_id, (int) $row->amount, $row->currency);
        });
    }

    private static function forms(Carbon $from, Carbon $to): Collection
    {
        return FormEntry::with('form')->whereNull('recurring')->whereNotNull('payment')->whereBetween('created_at', [$from, $to])->get()
            ->filter(fn (FormEntry $entry) => ($entry->payment['status'] ?? null) === 'paid' && ! empty($entry->payment['live']))
            ->map(fn (FormEntry $entry) => self::line($entry->created_at, ($entry->form?->payment['type'] ?? null) === 'choose' ? 'donations' : 'form',
                (string) $entry->form?->name, collect($entry->answers)->first()['value'] ?? '', self::emailIn($entry), $entry->user_id,
                Money::keep($entry->payment['amount'], $entry->payment['currency']), $entry->payment['currency']));
    }

    private static function emailIn(FormEntry $entry): string
    {
        return (string) (collect($entry->answers)->pluck('value')->first(fn ($value) => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL)) ?? '');
    }

    /** Tuition taken in cash, by cheque and the like, written down by staff. */
    private static function byHand(Carbon $from, Carbon $to): Collection
    {
        return TuitionEntry::with('user')->where('kind', 'payment')->whereNull('source')->whereBetween('created_at', [$from, $to])->get()
            ->map(fn (TuitionEntry $one) => self::line($one->created_at, 'tuition', $one->description, $one->user?->name, $one->user?->email, $one->user_id, abs((int) $one->amount), Money::currency()));
    }
}
