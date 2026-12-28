<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Program;
use App\Services\Admissions;
use App\Services\Enrollment;
use App\Support\Audience;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Enrolling from a course's or program's own page. Paying is done on the order it makes. */
class EnrollController extends Controller
{
    public function course(Request $request, string $slug, Enrollment $enrollment)
    {
        return $this->enroll($request, Course::where('slug', $slug)->firstOrFail(), '/courses/', $enrollment);
    }

    public function program(Request $request, string $slug, Enrollment $enrollment)
    {
        return $this->enroll($request, Program::where('slug', $slug)->firstOrFail(), '/programs/', $enrollment);
    }

    public function applyCourse(Request $request, string $slug, Admissions $admissions, Enrollment $enrollment)
    {
        return $this->apply($request, Course::where('slug', $slug)->firstOrFail(), '/courses/', $admissions, $enrollment);
    }

    public function applyProgram(Request $request, string $slug, Admissions $admissions, Enrollment $enrollment)
    {
        return $this->apply($request, Program::where('slug', $slug)->firstOrFail(), '/programs/', $admissions, $enrollment);
    }

    private function apply(Request $request, Course|Program $what, string $path, Admissions $admissions, Enrollment $enrollment)
    {
        $back = redirect($path.$what->slug);
        $user = $request->user();

        // Signing in brings them here by a plain visit; only a press applies.
        if (! $request->isMethod('post')) {
            return $back;
        }

        abort_unless($what->approval && $what->price !== null && $what->published && (new Audience($user))->allows($what->audience), 404);
        $note = $request->validate(['note' => ['nullable', 'string', 'max:5000']])['note'] ?? null;

        if (! $enrollment->of($what, $user)) {
            Cache::lock("enroll:{$user->id}", 30)->block(10, fn () => $admissions->apply($what, $user, $note));
        }

        return $back;
    }

    private function enroll(Request $request, Course|Program $what, string $path, Enrollment $enrollment)
    {
        $back = redirect($path.$what->slug);
        $user = $request->user();

        // Someone sent to sign in comes back here by a plain visit, and only presses from there.
        if (! $request->isMethod('post') || ! $enrollment->offered($what, $user)) {
            return $back;
        }

        // Pressed twice, it is still one enrollment and one order.
        return Cache::lock("enroll:{$user->id}", 30)->block(10, function () use ($what, $user, $enrollment, $back) {
            if ($enrollment->of($what, $user)) {
                return $back;
            }

            if ($what->price === 0) {
                $enrollment->enroll($what, $user->id, $what->months);

                return $back;
            }

            $order = $enrollment->order($what, $user, app()->getLocale());

            return redirect('/order/'.$order->token);
        });
    }
}
