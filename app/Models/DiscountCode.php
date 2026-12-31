<?php

namespace App\Models;

use App\Support\Today;
use Illuminate\Database\Eloquent\Model;

/** Money off for whoever has the word. Each site has its own. */
class DiscountCode extends Model
{
    protected $fillable = ['code', 'percent', 'amount', 'minimum', 'most_uses', 'ends', 'active', 'products', 'courses', 'programs', 'free_shipping', 'payments', 'tuition'];

    protected $casts = [
        'percent' => 'float', 'amount' => 'integer', 'minimum' => 'integer', 'most_uses' => 'integer', 'uses' => 'integer',
        'ends' => 'date', 'active' => 'boolean', 'products' => 'array', 'courses' => 'array', 'programs' => 'array', 'free_shipping' => 'boolean', 'payments' => 'integer', 'tuition' => 'boolean',
    ];

    public static function named(?string $typed): ?self
    {
        $typed = mb_strtoupper(trim((string) $typed));

        return $typed === '' ? null : static::where('code', $typed)->first();
    }

    public function usable(int $subtotal): bool
    {
        return $this->active
            // Good to the end of its last day.
            && ($this->ends === null || $this->ends->toDateString() >= Today::date()->toDateString())
            && ($this->most_uses === null || $this->uses < $this->most_uses)
            && ($this->minimum === null || $subtotal >= $this->minimum);
    }

    /** Whether sending costs nothing with this code, for an order of this much. */
    public function sendsFree(int $subtotal): bool
    {
        return $this->free_shipping && $this->usable($subtotal);
    }

    /**
     * What comes off each line, in the order given. Nothing when the code cannot be used on them.
     *
     * @param  list<array{product?: ?int, course?: ?int, program?: ?int, total: int}>  $lines
     * @return list<int>
     */
    public function off(array $lines): array
    {
        $none = array_fill(0, count($lines), 0);

        if (! $this->usable(array_sum(array_column($lines, 'total')))) {
            return $none;
        }

        $eligible = array_filter($lines, $this->covers(...));
        $on = array_sum(array_column($eligible, 'total'));

        if ($on === 0) {
            return $none;
        }

        // A code for free sending alone takes nothing off what is bought.
        $left = $all = $this->percent !== null ? (int) round($on * $this->percent / 100) : min((int) $this->amount, $on);
        $last = array_key_last($eligible);

        foreach ($eligible as $i => $line) {
            // Shared out by size, the last taking what rounding left over.
            $none[$i] = $i === $last ? $left : min($left, (int) round($all * $line['total'] / $on));
            $left -= $none[$i];
        }

        return $none;
    }

    /** A code naming nothing is good on everything, unless it is for tuition; one naming anything is good on those alone. */
    private function covers(array $line): bool
    {
        if (! $this->products && ! $this->courses && ! $this->programs) {
            // A scholarship code must not empty the shop.
            return ! $this->tuition;
        }

        return in_array($line['product'] ?? null, $this->products ?? [], true)
            || in_array($line['course'] ?? null, $this->courses ?? [], true)
            || in_array($line['program'] ?? null, $this->programs ?? [], true);
    }
}
