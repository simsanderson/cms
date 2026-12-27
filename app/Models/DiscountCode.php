<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money off for whoever has the word. Each site has its own. */
class DiscountCode extends Model
{
    protected $fillable = ['code', 'percent', 'amount', 'minimum', 'most_uses', 'ends', 'active', 'products'];

    protected $casts = [
        'percent' => 'float', 'amount' => 'integer', 'minimum' => 'integer', 'most_uses' => 'integer', 'uses' => 'integer',
        'ends' => 'date', 'active' => 'boolean', 'products' => 'array',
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
            && ($this->ends === null || ! $this->ends->endOfDay()->isPast())
            && ($this->most_uses === null || $this->uses < $this->most_uses)
            && ($this->minimum === null || $subtotal >= $this->minimum);
    }

    /**
     * What comes off each line, in the order given. Nothing when the code cannot be used on them.
     *
     * @param  list<array{product: int, total: int}>  $lines
     * @return list<int>
     */
    public function off(array $lines): array
    {
        $none = array_fill(0, count($lines), 0);

        if (! $this->usable(array_sum(array_column($lines, 'total')))) {
            return $none;
        }

        $eligible = array_filter($lines, fn (array $line) => ! $this->products || in_array($line['product'], $this->products, true));
        $on = array_sum(array_column($eligible, 'total'));

        if ($on === 0) {
            return $none;
        }

        $left = $all = $this->percent !== null ? (int) round($on * $this->percent / 100) : min((int) $this->amount, $on);
        $last = array_key_last($eligible);

        foreach ($eligible as $i => $line) {
            // Shared out by size, the last taking what rounding left over.
            $none[$i] = $i === $last ? $left : min($left, (int) round($all * $line['total'] / $on));
            $left -= $none[$i];
        }

        return $none;
    }
}
