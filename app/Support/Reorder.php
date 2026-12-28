<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Keeps a new order for what belongs to one thing, given as every id in the order wanted. */
class Reorder
{
    public static function keep(HasMany $many, Request $request): void
    {
        $ids = array_map(intval(...), $request->validate(['ids' => ['required', 'array', 'max:2000'], 'ids.*' => ['integer', 'distinct']])['ids']);
        $has = $many->pluck('id')->all();

        // Someone else may have added or removed one since the page was drawn.
        if (array_diff($has, $ids) !== [] || array_diff($ids, $has) !== []) {
            throw ValidationException::withMessages(['ids' => __('The list has changed. Please try again.')]);
        }

        foreach ($ids as $position => $id) {
            $many->getRelated()->newQuery()->whereKey($id)->update(['position' => $position]);
        }
    }
}
