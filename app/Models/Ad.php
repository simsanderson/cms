<?php

namespace App\Models;

use App\Support\Today;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** An ad sold to an advertiser: a picture and a link, shown in one spot between two dates. */
class Ad extends Model
{
    protected $fillable = ['name', 'advertiser', 'spot', 'image_id', 'url', 'starts_on', 'ends_on', 'paused'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'paused' => 'boolean', 'views' => 'integer', 'clicks' => 'integer'];

    /** @return array<string, string> the places an ad can be sold for */
    public static function spots(): array
    {
        return ['top' => __('Top of the page'), 'middle' => __('In the middle'), 'side' => __('Side column'), 'bottom' => __('Foot of the page')];
    }

    public function image()
    {
        return $this->belongsTo(Media::class, 'image_id');
    }

    /** Within its dates, not paused, and with a picture anyone may see. */
    public function scopeRunning(Builder $query): void
    {
        $query->where('paused', false)
            ->where(fn (Builder $query) => $query->whereNull('starts_on')->orWhereDate('starts_on', '<=', Today::date()->toDateString()))
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', Today::date()->toDateString()))
            ->whereHas('image', fn (Builder $query) => $query->where('disk', '!=', 'local'));
    }

    public function state(): string
    {
        return match (true) {
            $this->paused => __('Paused'),
            (bool) $this->starts_on?->isAfter(Today::date()) => __('Not started'),
            (bool) $this->ends_on?->isBefore(Today::date()) => __('Ended'),
            default => __('Running'),
        };
    }
}
