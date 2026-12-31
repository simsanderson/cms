<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Plain;

/** "Contains", with what was typed taken literally on MySQL and SQLite alike. */
class Search
{
    public static function orContains(Builder|Plain $query, string $column, string $term): Builder|Plain
    {
        // A backslash as the escape sign is written differently by the two, so another one is used.
        return $query->orWhereRaw($query->getGrammar()->wrap($column)." like ? escape '!'", ['%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%']);
    }
}
