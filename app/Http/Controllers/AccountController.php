<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\EventSignup;
use App\Models\MemberLevel;
use App\Models\LibrarySubscription;
use App\Models\Video;
use App\Services\Library;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\PaymentPlan;
use App\Models\Program;
use App\Models\ProgramStudent;
use App\Models\Submission;
use App\Support\Audience;
use App\Services\Enrollment as Enrolling;
use App\Services\Progress;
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

        // The courses they are enrolled in, have opened or have worked in, each with the lesson they were on.
        $audience = new Audience($user);
        $enrolled = Enrollment::running()->where('user_id', $user->id)->latest('id')->get();
        $visits = DB::table('course_visits')->where('user_id', $user->id)->latest('updated_at')->latest('id')->get()->keyBy('course_id');
        $worked = DB::table('lesson_progress')->join('lessons', 'lessons.id', '=', 'lesson_progress.lesson_id')->where('user_id', $user->id)->pluck('lessons.course_id');
        $courses = $visits->keys()->merge($enrolled->pluck('course_id')->filter())->merge($worked)->map(fn ($id) => (int) $id)->unique()
            ->map(function (int $id) use ($user, $audience, $enrolled, $visits) {
                $course = Course::find($id);
                $mine = $enrolled->firstWhere('course_id', $id);

                return $course && ($mine || $user->role->editsContent() || ($course->published && $audience->allows($course->audience)))
                    ? (object) ['course' => $course, 'progress' => app(Progress::class)->course($course, $user->id), 'ends' => $mine?->ends_at, 'lesson' => $course->lessons()->where('published', true)->find($visits->get($id)?->lesson_id)]
                    : null;
            })->filter()->values();
        $anyCourses = Course::where('published', true)->get()->contains(fn (Course $course) => $audience->allows($course->audience));

        // Programs staff have them down for, and those holding a course they have opened.
        $records = ProgramStudent::where('user_id', $user->id)->get()->keyBy('program_id');
        $programs = Program::where('published', true)->where(fn (Builder $query) => $query->whereIn('id', $records->keys())
            ->orWhereIn('id', $enrolled->pluck('program_id')->filter())
            ->orWhereHas('courses', fn (Builder $query) => $query->whereIn('courses.id', $courses->pluck('course.id'))))
            ->orderBy('title')->get()->filter(fn (Program $program) => $user->role->editsContent() || $audience->allows($program->audience))
            ->map(fn (Program $program) => (object) ['program' => $program, 'ends' => $enrolled->firstWhere('program_id', $program->id)?->ends_at, 'finished' => (bool) $records->get($program->id)?->finished_at])->values();

        // The latest of each thing they have handed in.
        $work = Submission::where('user_id', $user->id)->with('work.course')->orderByDesc('id')->get()->unique('work_id')->take(20);

        // What they have asked for and are not yet in.
        $applications = Application::where('user_id', $user->id)->with(['course', 'program'])->latest('id')->get()
            ->reject(fn (Application $one) => app(Enrolling::class)->of($one->what(), $user))->values();

        // What they are paying for in parts.
        $plans = PaymentPlan::where('user_id', $user->id)->where('paid', '>', 0)->with('order.items')->latest('id')->get();

        $certificates = Certificate::where('user_id', $user->id)->whereNull('withdrawn_at')->with(['course', 'program'])->latest('id')->get();

        $memberships = $enrolled->whereNotNull('member_level_id')->loadMissing('memberLevel')
            // Renewed early, it is one membership lasting to the later date.
            ->sortByDesc(fn (Enrollment $one) => $one->ends_at?->timestamp ?? PHP_INT_MAX)->unique('member_level_id')->values();
        $canJoin = MemberLevel::sold()->exists();

        $library = app(Library::class)->access($user);
        $subscriptions = LibrarySubscription::where('user_id', $user->id)->where(fn (Builder $query) => $query->where('status', 'active')->orWhere('paid_until', '>', now()))->latest('id')->get();
        $hasVideos = Video::where('published', true)->exists();

        $coming = EventSignup::where(fn (Builder $query) => $query->where('user_id', $user->id)->orWhere('email', mb_strtolower($user->email)))
            ->where('starts_at', '>', now()->utc())->with('event')->orderBy('starts_at')->get();

        $repeating = \App\Models\FormEntry::with('form')->where('user_id', $user->id)->where('recurring', 'active')->latest('id')->get();

        return response()->view('account', compact('repeating', 'coming', 'library', 'subscriptions', 'hasVideos', 'memberships', 'canJoin', 'certificates', 'plans', 'applications', 'user', 'downloads', 'orders', 'courses', 'anyCourses', 'programs', 'work'))->header('Cache-Control', 'private, no-store');
    }

    /** Asked first, on a page of its own. */
    public function repeating(Request $request, int $entry)
    {
        $entry = $this->theirs($request, $entry);

        return response()->view('confirm-action', [
            'heading' => __('Stop taking payments'),
            'lines' => [\App\Support\Own::t($entry->form->name), $entry->payment['amount'].' '.$entry->payment['currency'].' '.$entry->every()],
            'action' => url('/account/repeating/'.$entry->id), 'button' => __('Stop taking payments'),
        ]);
    }

    public function stopRepeating(Request $request, int $entry, \App\Services\Recurring $recurring)
    {
        return redirect('/account')->with('repeating_said', $recurring->stop($this->theirs($request, $entry))
            ? __('Stopped. No more will be taken.') : __('PayPal could not be asked') .'. '.__('Try again later.'));
    }

    private function theirs(Request $request, int $entry): \App\Models\FormEntry
    {
        return \App\Models\FormEntry::with('form')->where('user_id', $request->user()->id)->where('recurring', 'active')->findOrFail($entry);
    }
}
