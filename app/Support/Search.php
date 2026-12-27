<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

/** "Contains", with what was typed taken literally on MySQL and SQLite alike. */
class Search
{
    public static function orContains(Builder $query, string $column, string $term): Builder
    {
        // A backslash as the escape sign is written differently by the two, so another one is used.
        return $query->orWhereRaw($query->getGrammar()->wrap($column)." like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%']);
    }
}
