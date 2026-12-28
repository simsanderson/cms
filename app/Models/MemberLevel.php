<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class MemberLevel extends Model
{
    protected $fillable = ['library', 'library_months', 'name', 'rank', 'price', 'months', 'about'];

    protected $casts = ['library' => 'boolean', 'library_months' => 'integer', 'rank' => 'integer', 'price' => 'integer', 'months' => 'integer'];

    /** Those a person can join for themselves: with a price, which may be nothing. */
    public function scopeSold(Builder $query): void
    {
        $query->whereNotNull('price')->orderBy('rank');
    }

    /** What it costs and for how long, in words. */
    public function terms(): string
    {
        $price = $this->price ? Money::show($this->price) : __('Free');

        return match ($this->months) {
            null => $price,
            1 => __(':price for one month', ['price' => $price]),
            default => __(':price for :count months', ['price' => $price, 'count' => $this->months]),
        };
    }
}
