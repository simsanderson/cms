<?php

namespace App\Models;

use Closure;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;

/** Keeps how something read after each save, so an earlier one can be brought back. */
trait HasHistory
{
    /** What a version holds. Where it lives and who may read it are not turned back. */
    public const VERSIONED = ['title', 'excerpt', 'body', 'blocks', 'design', 'translations'];

    public const KEPT = 30;

    private static bool $recording = true;

    /** A model that keeps other words than a page's says which with a KEEPS constant. @return list<string> */
    private static function keptFields(object $record): array
    {
        return defined($record::class.'::KEEPS') ? $record::KEEPS : self::VERSIONED;
    }

    public static function bootHasHistory(): void
    {
        // What was there before the first change, for pages written before history was kept.
        static::updating(function (self $record) {
            if (self::$recording && $record->isDirty(self::keptFields($record)) && ! $record->revisions()->exists()) {
                $before = (new static)->setRawAttributes($record->getRawOriginal());
                $record->revisions()->create(['data' => Arr::only($before->attributesToArray(), self::keptFields($record)), 'user_id' => null]);
            }
        });

        static::saved(function (self $record) {
            if (self::$recording && ($record->wasRecentlyCreated && ! $record->revisions()->exists() || $record->wasChanged(self::keptFields($record)))) {
                $record->revisions()->create(['data' => Arr::only($record->attributesToArray(), self::keptFields($record)), 'user_id' => auth()->id()]);
                $oldest = $record->revisions()->latest('id')->skip(self::KEPT)->value('id');

                if ($oldest) {
                    $record->revisions()->where('id', '<=', $oldest)->delete();
                }
            }
        });

        // Kept while it is only in the trash.
        static::deleted(function (self $record) {
            if (! method_exists($record, 'isForceDeleting') || $record->isForceDeleting()) {
                $record->revisions()->delete();
            }
        });
    }

    public function initializeHasHistory(): void
    {
        $this->mergeCasts(['draft' => 'array']);
    }

    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'record');
    }

    /** For changes that are not anyone's writing, such as a file moving. */
    public static function unrecorded(Closure $do): void
    {
        self::$recording = false;

        try {
            $do();
        } finally {
            self::$recording = true;
        }
    }
}
