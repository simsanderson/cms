<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Submission;
use App\Support\Audience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** A signed-in person's own page: what they bought, the files they may have, and their details. */
class AccountController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        // Theirs by account, or by the address they proved is theirs: many buy before signing in.
        $theirs = fn (Builder $query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [$user->email]);

        $downloads = OrderItem::whereHas('order', fn (Builder $query) => $query->whereIn('status', ['paid', 'sent'])->where($theirs))
            ->whereHas('file')->with('order')->latest('id')->get()->unique('file_id');

        // A cancelled order is only of interest if money had moved.
        $orders = Order::where($theirs)->where(fn (Builder $query) => $query->where('status', '!=', 'cancelled')->orWhereNotNull('paid_at'))
            ->latest('id')->simplePaginate(20);

        // The courses they have opened, newest first, each with the lesson they were on.
        $audience = new Audience($user);
        $courses = DB::table('course_visits')->where('user_id', $user->id)->latest('updated_at')->latest('id')->get()
            ->map(function (object $visit) use ($user, $audience) {
                $course = Course::find($visit->course_id);

                return $course && ($user->role->editsContent() || ($course->published && $audience->allows($course->audience)))
                    ? (object) ['course' => $course, 'lesson' => $course->lessons()->where('published', true)->find($visit->lesson_id)]
                    : null;
            })->filter()->values();
        $anyCourses = Course::where('published', true)->get()->contains(fn (Course $course) => $audience->allows($course->audience));

        // Programs staff have them down for, and those holding a course they have opened.
        $records = ProgramStudent::where('user_id', $user->id)->get()->keyBy('program_id');
        $programs = Program::where('published', true)->where(fn (Builder $query) => $query->whereIn('id', $records->keys())
            ->orWhereHas('courses', fn (Builder $query) => $query->whereIn('courses.id', $courses->pluck('course.id'))))
            ->orderBy('title')->get()->filter(fn (Program $program) => $user->role->editsContent() || $audience->allows($program->audience))
            ->map(fn (Program $program) => (object) ['program' => $program, 'finished' => (bool) $records->get($program->id)?->finished_at])->values();

        // The latest of each thing they have handed in.
        $work = Submission::where('user_id', $user->id)->with('work.course')->orderByDesc('id')->get()->unique('work_id')->take(20);

        return response()->view('account', compact('user', 'downloads', 'orders', 'courses', 'anyCourses', 'programs', 'work'))->header('Cache-Control', 'private, no-store');
    }
}
