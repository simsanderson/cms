<?php

namespace App\Http\Controllers;

use App\Models\MemberLevel;
use App\Services\Enrollment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** The memberships a site offers, free or paid, and joining one. */
class MembershipController extends Controller
{
    public function index(Request $request, Enrollment $enrollment)
    {
        $user = $request->user();
        $levels = MemberLevel::sold()->get()->map(fn (MemberLevel $level) => (object) [
            'level' => $level,
            'mine' => $enrollment->of($level, $user),
            'offered' => $user === null || $enrollment->offered($level, $user),
        ]);

        return response()->view('membership', ['levels' => $levels])->header('Cache-Control', 'private, no-store');
    }

    public function join(Request $request, int $id, Enrollment $enrollment)
    {
        $level = MemberLevel::sold()->findOrFail($id);
        $user = $request->user();
        $back = redirect('/membership');

        // Signing in brings them here by a plain visit; only a press joins.
        if (! $request->isMethod('post') || ! $enrollment->offered($level, $user)) {
            return $back;
        }

        return Cache::lock("enroll:{$user->id}", 30)->block(10, function () use ($level, $user, $enrollment, $back) {
            if (! $enrollment->offered($level, $user)) {
                return $back;
            }

            if ($level->price === 0) {
                $enrollment->enroll($level, $user->id, $level->months);

                return $back->with('joined', $level->id);
            }

            return redirect('/order/'.$enrollment->order($level, $user, app()->getLocale())->token);
        });
    }
}
