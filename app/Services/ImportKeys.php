<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Remembers what each old thing became here. It outlasts the thing itself: what was deleted here
 * after being brought stays deleted, and what was renamed here is still known.
 */
class ImportKeys
{
    public static function get(string $kind, int|string $old): ?int
    {
        $id = DB::table('import_keys')->where('kind', $kind)->where('old', (string) $old)->value('new_id');

        return $id === null ? null : (int) $id;
    }

    /** True the first time something without a number of its own is brought, so a later run leaves what was since removed. */
    public static function first(string $kind, string $mark): bool
    {
        return DB::table('import_keys')->insertOrIgnore(['kind' => $kind, 'old' => md5($mark), 'new_id' => 0]) > 0;
    }

    public static function put(string $kind, int|string $old, int $new): void
    {
        DB::table('import_keys')->updateOrInsert(['kind' => $kind, 'old' => (string) $old], ['new_id' => $new]);
    }
}
