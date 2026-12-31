<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Search;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Finds an account by name or email, for the screens that add one. Each route sits behind the
 * same ability as its screen, and nothing but the id, name and email goes back.
 */
class PeopleController extends Controller
{
    public function all(Request $request): JsonResponse
    {
        return $this->found($request, User::query());
    }

    /** Those who can have a bed: members whose account is ready. */
    public function members(Request $request): JsonResponse
    {
        return $this->found($request, User::where('role', 'member')->whereNull('pending'));
    }

    private function found(Request $request, Builder $query): JsonResponse
    {
        $typed = mb_substr(trim((string) $request->query('q')), 0, 100);

        if (mb_strlen($typed) < 2) {
            return response()->json([]);
        }

        $people = $query->where(function (Builder $query) use ($typed) {
            Search::orContains($query, 'name', $typed);
            Search::orContains($query, 'email', $typed);
        })->orderBy('name')->limit(10)->get(['id', 'name', 'email']);

        return response()->json($people->map(fn (User $one) => ['id' => $one->id, 'name' => $one->name, 'email' => $one->email]));
    }
}
