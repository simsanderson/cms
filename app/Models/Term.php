<?php

namespace App\Models;

use App\Support\Today;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A stretch of the school year in which classes are taught. */
class Term extends Model
{
    protected $table = 'academy_terms';

    protected $fillable = ['name', 'starts_on', 'ends_on', 'registration_opens', 'registration_closes'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'registration_opens' => 'date', 'registration_closes' => 'date'];

    public function classes(): HasMany
    {
        return $this->hasMany(SchoolClass::class, 'term_id');
    }

    /** Those not yet over. */
    public function scopeCurrent(Builder $query): void
    {
        $query->whereDate('ends_on', '>=', Today::date()->toDateString());
    }

    /** Whether students may register today; with no days set, until the term ends. */
    public function registering(): bool
    {
        $today = Today::date();

        return $today->lte($this->registration_closes ?? $this->ends_on)
            && (! $this->registration_opens || $today->gte($this->registration_opens));
    }
}
