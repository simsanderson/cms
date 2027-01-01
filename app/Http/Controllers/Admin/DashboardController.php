<?php

namespace App\Http\Controllers\Admin;

use App\Support\OwnStudents;
use App\Http\Controllers\Controller;
use App\Models\Application;
use App\Models\Appointment;
use App\Models\Comment;
use App\Models\ProductReview;
use App\Models\CourseQuestion;
use App\Models\FormEntry;
use App\Models\Order;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Services\Academy;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
            ['content', __('Comments to approve'), '/admin/comments?state=waiting', fn () => Comment::where('approved', false)->count()],
            ['store', __('Reviews to approve'), '/admin/reviews?state=waiting', fn () => ProductReview::where('approved', false)->count()],
            ['users', __('Asked to be removed'), '/admin/users?status=removal', fn () => User::whereNotNull('removal_asked_at')->count()],
        ];
        // What can be answered here without opening anything: the oldest first.
        $answer = collect([
            ['content', __('Comments'), fn () => Comment::with('post')->where('approved', false)->oldest()->limit(5)->get()
                ->map(fn (Comment $one) => [$one->name.' · '.$one->post->title, $one->body, "/admin/comments/{$one->id}", '/admin/comments'])],
            ['store', __('Reviews'), fn () => ProductReview::with(['product', 'user'])->where('approved', false)->oldest()->limit(5)->get()
                ->map(fn (ProductReview $one) => [$one->user->name.' · '.$one->product->title.' · '.str_repeat('★', $one->stars), (string) $one->body, "/admin/reviews/{$one->id}", '/admin/reviews'])],
            ['users', __('Accounts'), fn () => User::where('pending', 'approval')->oldest()->limit(5)->get()
                ->map(fn (User $one) => [$one->name, $one->email, "/admin/users/{$one->id}/approve", "/admin/users/{$one->id}"])],
            ['learning', __('Applications'), fn () => Application::with(['user', 'course', 'program'])->where('status', 'waiting')->oldest()->limit(5)->get()
                ->map(fn (Application $one) => [$one->user->name, $one->what()->title, "/admin/applications/{$one->id}/approve", "/admin/applications/{$one->id}"])],
        ])->filter(fn (array $one) => $user->can($one[0]))
            ->map(fn (array $one) => ['label' => $one[1], 'items' => $one[2]()->map(fn (array $item) => [
                'title' => $item[0], 'text' => Str::limit($item[1], 200), 'approve' => $item[2], 'open' => $item[3],
            ])->values()])
            ->filter(fn (array $one) => $one['items']->isNotEmpty())->values();
        $soon = $user->can('forms') ? Appointment::with('type')->whereBetween('starts_at', [now()->utc()->subHour(), now()->utc()->addDays(2)])->orderBy('starts_at')->limit(10)->get()
            ->map(fn (Appointment $one) => ['id' => $one->id, 'title' => $one->name.' · '.$one->type->name, 'when' => $one->when()])->values() : [];
        // What is listed below in full needs no card counting it as well.
        $listed = $answer->filter(fn (array $one) => count($one['items']) < 5)->map(fn (array $one) => match ($one['label']) {
            __('Comments') => __('Comments to approve'), __('Reviews') => __('Reviews to approve'),
            __('Accounts') => __('Accounts to approve'), default => __('Applications to answer'),
        })->all();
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
                ->map(fn (array $one) => ['label' => $one[1], 'url' => $one[2], 'count' => $one[3]()])->filter(fn (array $one) => $one['count'] > 0 && ! in_array($one['label'], $listed, true))->values(),
            // Those who teach but do not run the school get their own classes, one press from the register and the grades.
            'classes' => $user->can('classes') && ! $user->can('learning') && Academy::on()
                ? SchoolClass::with(['course', 'term'])->whereJsonContains('teachers', $user->id)->whereIn('term_id', Term::current()->select('id'))->get()
                    ->map(fn (SchoolClass $one) => ['id' => $one->id, 'name' => $one->name(), 'about' => implode(' · ', array_filter([$one->term->name, $one->when()])), 'grades' => $user->can('mark')])
                    ->sortBy('name')->values()
                : [],
            'answer' => $answer,
            'soon' => $soon,
            'start' => collect($start)->filter(fn (array $one) => $user->can($one[0]))->map(fn (array $one) => ['label' => $one[1], 'url' => $one[2]])->values(),
        ]);
    }
}
