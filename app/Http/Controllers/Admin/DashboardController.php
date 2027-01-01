<?php

namespace App\Http\Controllers\Admin;

use App\Support\OwnStudents;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\CourseQuestion;
use App\Models\FormEntry;
use App\Models\Order;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Services\Academy;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** The first screen: what is waiting for this person, and the things they start most. */
class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        $user = $request->user();
        $waiting = [
            ['learning', __('Applications to answer'), '/admin/applications', fn () => Application::where('status', 'waiting')->count()],
            ['mark', __('Work to grade'), '/admin/marking', fn () => OwnStudents::submissions(Submission::where('status', 'waiting'), $user)->count()],
            ['mark', __('Questions to answer'), '/admin/questions', fn () => OwnStudents::questions(CourseQuestion::whereNull('parent_id')->whereNull('answered_at'), $user)->count()],
            ['orders', __('Orders to send'), '/admin/orders?status=paid', fn () => Order::real()->with('items')->where('status', 'paid')->get()->filter->shipped()->count()],
            ['forms', __('New form entries'), '/admin/forms', fn () => FormEntry::whereNull('read_at')->count()],
            ['users', __('Accounts to approve'), '/admin/users?status=approval', fn () => User::where('pending', 'approval')->count()],
        ];
        $start = [
            ['content', __('New page'), '/admin/pages/create'],
            ['content', __('New post'), '/admin/posts/create'],
            ['content', __('New event'), '/admin/events/create'],
            ['courses', __('New course'), '/admin/courses/create'],
            ['forms', __('New form'), '/admin/forms/create'],
            ['store', __('New product'), '/admin/products/create'],
            ['content', __('Upload a file'), '/admin/media'],
        ];

        return Inertia::render('dashboard', [
            'steps' => \App\Support\FirstSteps::for($user),
            'waiting' => collect($waiting)->filter(fn (array $one) => $user->can($one[0]))
                ->map(fn (array $one) => ['label' => $one[1], 'url' => $one[2], 'count' => $one[3]()])->filter(fn (array $one) => $one['count'] > 0)->values(),
            // Those who teach but do not run the school get their own classes, one press from the register and the grades.
            'classes' => $user->can('classes') && ! $user->can('learning') && Academy::on()
                ? SchoolClass::with(['course', 'term'])->whereJsonContains('teachers', $user->id)->whereIn('term_id', Term::current()->select('id'))->get()
                    ->map(fn (SchoolClass $one) => ['id' => $one->id, 'name' => $one->name(), 'about' => implode(' · ', array_filter([$one->term->name, $one->when()])), 'grades' => $user->can('mark')])
                    ->sortBy('name')->values()
                : [],
            'start' => collect($start)->filter(fn (array $one) => $user->can($one[0]))->map(fn (array $one) => ['label' => $one[1], 'url' => $one[2]])->values(),
        ]);
    }
}
