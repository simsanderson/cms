<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Who else has the same thing open for writing. Each open screen says so every little while. */
class EditingController extends Controller
{
    private const FRESH = 50;

    public function __invoke(Request $request)
    {
        $data = $request->validate(['at' => ['required', 'string', 'max:120', 'regex:~^/admin/[a-z-]+/\d+(/(edit|builder))?$~'], 'gone' => ['boolean']]);
        // The writing screen and the builder of one page are one thing.
        $key = 'editing:'.preg_replace('~/(edit|builder)$~', '', $data['at']);
        $me = $request->user()->id;
        $there = array_filter(Cache::get($key, []), fn (array $one, int $id) => $one['at'] > time() - self::FRESH && $id !== $me, ARRAY_FILTER_USE_BOTH);

        Cache::put($key, $there + ($request->boolean('gone') ? [] : [$me => ['name' => $request->user()->name, 'at' => time()]]), self::FRESH);

        return response()->json(['others' => array_values(array_column($there, 'name'))]);
    }
}
