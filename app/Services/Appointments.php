<?php

namespace App\Services;

use App\Mail\SiteNotice;
use App\Models\Appointment;
use App\Models\User;
use App\Support\Own;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Telling people about the times they have booked. */
class Appointments
{
    public function __construct(private Notifier $notifier) {}

    public function booked(Appointment $one): void
    {
        $this->tell($one, fn () => __('Your appointment is booked: :what', ['what' => Own::t($one->type->name)]),
            fn () => implode("\n", array_filter([$one->when(), $one->type->place, __('If you cannot come, open the link to cancel.')])));
        $this->tellStaff($one, fn () => __('Someone booked an appointment'));
    }

    /** Cancelled by staff: the person is told. Cancelled by the person: staff are. */
    public function cancelled(Appointment $one, bool $byStaff): void
    {
        if ($byStaff) {
            $this->tell($one, fn () => __('Your appointment was cancelled: :what', ['what' => Own::t($one->type->name)]),
                fn () => __('The time booked, :when, is no longer happening. Please choose another.', ['when' => $one->when()]), url('/book/'.$one->type->slug));
        } else {
            $this->tellStaff($one, fn () => __('An appointment was cancelled'));
        }
    }

    /** The day before, a few at a time as visits come in: no scheduled task is needed on the host. */
    public function remind(): void
    {
        $due = Appointment::with(['type', 'user'])->whereNull('reminded_at')->whereBetween('starts_at', [now()->utc(), now()->utc()->addDay()])->limit(20)->get();

        foreach ($due as $one) {
            // Claimed first, so two visits at once do not write twice.
            if (Appointment::whereKey($one->id)->whereNull('reminded_at')->update(['reminded_at' => now()])) {
                $this->tell($one, fn () => __('Reminder: “:what”', ['what' => Own::t($one->type->name)]),
                    fn () => implode("\n", array_filter([$one->when(), $one->type->place])), null, 'reminder');
            }
        }
    }

    private function tell(Appointment $one, Closure $title, Closure $body, ?string $url = null, ?string $kind = null): void
    {
        $url ??= url('/book/cancel/'.$one->token);

        if ($one->user && mb_strtolower($one->user->email) === $one->email) {
            $this->notifier->send([$one->user], $title, $body, $url, [], $kind);

            return;
        }

        try {
            Languages::in($one->language, fn () => Mail::to($one->email, $one->name)->send(new SiteNotice($title(), $body(), $url)));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function tellStaff(Appointment $one, Closure $title): void
    {
        $people = User::whereIn('id', $one->type->notify ?? [])->get()->filter(fn (User $user) => Gate::forUser($user)->allows('forms'));

        if ($people->isEmpty()) {
            return;
        }

        $this->notifier->send($people, $title,
            fn () => Own::t($one->type->name)."\n".$one->when()."\n".$one->name.' <'.$one->email.'>'.($one->phone ? ' '.$one->phone : '').($one->note ? "\n".$one->note : ''),
            url('/admin/appointments'), [], 'event-signup');
    }
}
