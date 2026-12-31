<?php

namespace App\Services;

use App\Support\Told;
use App\Models\Application;
use App\Models\Course;
use App\Models\Program;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/** Asking to be let in, and the answer: approval sends the way to pay, and paying enrolls. */
class Admissions
{
    public function __construct(private Enrollment $enrollment, private Notifier $notifier) {}

    public function apply(Course|Program $what, User $user, ?string $note): void
    {
        $application = $this->enrollment->application($what, $user);

        // Asked already, or answered yes: nothing to ask again.
        if ($application && $application->status !== 'declined') {
            return;
        }

        $application ??= new Application(['user_id' => $user->id, $what instanceof Course ? 'course_id' : 'program_id' => $what->id]);
        $application->fill(['status' => 'waiting', 'note' => $note, 'decided_by' => null, 'decided_at' => null])->save();

        [$people, $addresses] = Told::who('applications', User::where('role', '!=', 'member')->get()->filter(fn (User $one) => Gate::forUser($one)->allows('learning')));

        $this->notifier->send(
            $people,
            fn () => __('Someone applied'),
            fn () => __(':name asks to be let into “:what”.', ['name' => $user->name, 'what' => $what->title]).($note ? "\n\n".$note : ''),
            url('/admin/applications'), $addresses, 'application'
        );
    }

    /**
     * Approves, then enrolls them if it costs nothing or sends them the way to pay.
     *
     * @return array{0: string, 1: array<string>} 'enrolled', 'sent' or 'blocked', and what did not go out
     */
    public function approve(Application $application, int $by): array
    {
        $what = $application->what();
        $user = $application->user;
        $application->update(['status' => 'approved', 'decided_by' => $by, 'decided_at' => now()]);

        if ($this->enrollment->of($what, $user) || $this->enrollment->has($what, $user)) {
            return ['enrolled', []];
        }

        // Something else still stands in the way, such as a program to finish first.
        if (! $this->enrollment->offered($what, $user)) {
            return ['blocked', []];
        }

        $title = fn () => __('You are approved for “:what”', ['what' => $what->shown('title')]);

        if ($what->price === 0) {
            $this->enrollment->enroll($what, $user->id, $what->months);
            $url = url(($what instanceof Course ? '/courses/' : '/programs/').$what->slug);

            return ['enrolled', $this->notifier->send([$user], $title, fn () => __('You are enrolled and can start now.'), $url)];
        }

        $order = Languages::in($user->preferredLocale(), fn () => $this->enrollment->order($what, $user, app()->getLocale()));

        return ['sent', $this->notifier->send([$user], $title,
            fn () => __('To take your place, sign in and pay :price. The link below opens your order.', ['price' => $order->money($order->total)]),
            url("/order/{$order->token}/open"))];
    }

    public function decline(Application $application, int $by, ?string $reason): array
    {
        $what = $application->what();
        $application->update(['status' => 'declined', 'decided_by' => $by, 'decided_at' => now()]);

        return $this->notifier->send([$application->user], fn () => __('Your application for “:what” was not approved', ['what' => $what->shown('title')]),
            fn () => $reason ?: __('Please write to us if you have questions.'));
    }
}
