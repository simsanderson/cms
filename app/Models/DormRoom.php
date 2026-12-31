<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A room in a building, with so many beds. */
class DormRoom extends Model
{
    protected $fillable = ['building', 'name', 'beds', 'for', 'charge'];

    protected $casts = ['beds' => 'integer', 'charge' => 'integer'];

    public function assignments(): HasMany
    {
        return $this->hasMany(DormAssignment::class, 'room_id');
    }

    /** "North Hall 12" */
    public function label(): string
    {
        return $this->building.' '.$this->name;
    }

    /** @return array<string, string> */
    public static function forWhom(): array
    {
        return ['men' => __('Men'), 'women' => __('Women')];
    }
}
