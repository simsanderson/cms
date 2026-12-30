<?php

namespace App\Http\Controllers;

use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Services\Academy;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Where a student finds the classes of each term, registers and drops. */
class AcademyController extends Controller
{
    public function index(Request $request, Academy $academy)
    {
        $user = $request->user();
        $mine = Registration::where('user_id', $user->id)->whereIn('status', ['registered', 'waiting'])->get()->keyBy('class_id');
        $terms = Term::current()->orderBy('starts_on')->with(['classes' => fn ($query) => $query->with(['course', 'term', 'requires'])])->get()
            ->map(fn (Term $term) => (object) ['term' => $term, 'classes' => $term->classes
                ->map(function (SchoolClass $class) use ($academy, $user, $mine) {
                    $place = $mine->get($class->id);
                    $refusal = $place ? null : $academy->refusal($class, $user);

                    // What is closed to this person altogether is not shown; what only waits on something is.
                    if (! $place && (! $class->published || ! $class->course->published || $refusal === __('This class is not open to you.'))) {
                        return null;
                    }

                    return (object) [
                        'class' => $class, 'place' => $place, 'refusal' => $refusal,
                        'left' => $class->seats === null ? null : max(0, $class->seats - $class->taken()),
                        'ahead' => $place?->status === 'waiting' ? $class->registrations()->where('status', 'waiting')->where('queued_at', '<', $place->queued_at)->count() : null,
                    ];
                })->filter()->sortBy(fn ($one) => mb_strtolower($one->class->name()))->values()]);

        return response()->view('academy.index', ['terms' => $terms])->header('Cache-Control', 'private, no-store');
    }

    public function register(Request $request, int $id, Academy $academy)
    {
        $class = SchoolClass::with(['course', 'term'])->findOrFail($id);

        try {
            $place = $academy->register($class, $request->user());
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['class'.$id => $e->getMessage()]);
        }

        return redirect('/academy#class-'.$id)->with('academy', $place->status === 'registered'
            ? __('You are registered for :class.', ['class' => $class->name()])
            : __('You are on the waiting list for :class. You are told if a seat comes free.', ['class' => $class->name()]));
    }

    public function drop(Request $request, int $id, Academy $academy)
    {
        $place = Registration::where('class_id', $id)->where('user_id', $request->user()->id)->whereIn('status', ['registered', 'waiting'])
            ->with('schoolClass.term', 'schoolClass.course')->firstOrFail();
        // A term that is over is a record, not something to leave.
        abort_if($place->schoolClass->term->ends_on->lt(now()->startOfDay()), 403);
        $academy->drop($place);

        return redirect('/academy#class-'.$id)->with('academy', __('You have dropped :class.', ['class' => $place->schoolClass->name()]));
    }
}
