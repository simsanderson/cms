<?php

namespace App\Services;

use App\Models\Lesson;
use App\Models\Media;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Files sent along with what someone writes, by people who do not have the media library.
 * One that is replaced or taken off goes, so its address stops working.
 */
class Uploads
{
    public function __construct(private MediaLibrary $library) {}

    public function add(UploadedFile $file): int
    {
        return $this->library->add($file)->id;
    }

    /** Kept where something else has since taken it from the library. */
    public function drop(int $id): void
    {
        if (! $this->used($id) && $media = Media::find($id)) {
            $this->library->remove($media);
        }
    }

    private function used(int $id): bool
    {
        // Whatever the database itself says points at a file, so nothing added later is forgotten.
        foreach (Schema::getTables() as $table) {
            foreach (Schema::getForeignKeys($table['name']) as $key) {
                if (str_ends_with($key['foreign_table'], 'media') && DB::table($table['name'])->where($key['columns'][0], $id)->exists()) {
                    return true;
                }
            }
        }

        // And the lists of files kept in one column.
        return Lesson::using($id) !== null || Product::whereJsonContains('pictures', $id)->exists();
    }
}
