<?php

namespace App\Models;

use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Deleting puts it in the trash, from which it can be brought back. An address is given up while
 * it is there, so something new can take it.
 */
trait Trashable
{
    use SoftDeletes {
        runSoftDelete as protected markTrashed;
    }

    protected function runSoftDelete()
    {
        if (isset($this->attributes['slug'])) {
            $slug = $this->slug.'~'.$this->getKey();
            $this->newModelQuery()->whereKey($this->getKey())->update(['slug' => $slug]);
            $this->attributes['slug'] = $slug;
            $this->syncOriginalAttribute('slug');
        }

        $this->markTrashed();
    }

    /** The address it had, without what the trash added. */
    public static function addressBefore(string $slug): string
    {
        return preg_replace('/~\d+$/', '', $slug);
    }

    public function bringBack(): void
    {
        if (isset($this->attributes['slug'])) {
            $base = self::addressBefore($this->slug);

            for ($slug = $base, $n = 2; static::where('slug', $slug)->exists(); $n++) {
                $slug = "$base-$n";
            }

            $this->slug = $slug;
        }

        $this->restore();
    }
}
