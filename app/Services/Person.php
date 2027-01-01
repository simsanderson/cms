<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Enrollment;
use App\Models\EventSignup;
use App\Models\FormEntry;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;

/** What the site holds about one person that staff work with. Each part only for those who may see it. */
class Person
{
    /** @return array<string, mixed> */
    public static function about(User $user, User $reader): array
    {
        $gate = Gate::forUser($reader);
        $day = fn ($date) => $date?->translatedFormat('j M Y') ?? '';
        $email = mb_strtolower($user->email);
        $theirs = fn ($query) => $query->where('user_id', $user->id)->orWhereRaw('lower(email) = ?', [$email]);
        $row = fn (string $text, string $note = '', ?string $url = null) => compact('text', 'note', 'url');

        $parts = [
            ['orders', __('Orders'), fn () => Order::where($theirs)->latest('id')->limit(25)->get()->map(fn (Order $one) => $row(
                __('Order :number', ['number' => $one->number()]).' · '.$one->money($one->total),
                trim($day($one->created_at).' · '.__(ucfirst($one->status))), "/admin/orders/{$one->id}"))],
            ['learning', __('Courses and memberships'), fn () => Enrollment::with(['course', 'program', 'memberLevel'])->where('user_id', $user->id)->latest('id')->limit(50)->get()->map(fn (Enrollment $one) => $row(
                (string) ($one->course?->title ?? $one->program?->title ?? $one->memberLevel?->name),
                $one->ended_at ? __('Ended :date', ['date' => $day($one->ended_at)]) : ($one->ends_at ? __('Until :date', ['date' => $day($one->ends_at)]) : __('Since :date', ['date' => $day($one->created_at)]))))],
            ['forms', __('Forms sent'), fn () => FormEntry::with('form')->where(fn ($query) => $query->where('user_id', $user->id)
                ->orWhereRaw('lower(answers) like ? escape ?', ['%"'.addcslashes($email, '%_\\').'"%', '\\']))->latest('id')->limit(25)->get()->map(fn (FormEntry $one) => $row(
                (string) $one->form?->name,
                trim($day($one->created_at).($one->recurring ? ' · '.__('Repeating payment') : '')), "/admin/forms/{$one->form_id}/entries"))],
            ['forms', __('Appointments'), fn () => Appointment::with('type')->where($theirs)->latest('starts_at')->limit(25)->get()->map(fn (Appointment $one) => $row($one->type->name, $one->when()))],
            ['content', __('Event sign-ups'), fn () => EventSignup::with('event')->where($theirs)->latest('id')->limit(25)->get()->map(fn (EventSignup $one) => $row(
                (string) $one->event?->title, trim($day($one->starts_at).($one->waiting ? ' · '.__('Waiting list') : ''))))],
        ];

        return [
            'person' => [
                'name' => $user->name, 'email' => $user->email, 'facts' => array_values(array_filter([
                    [__('Role'), $user->role->label()],
                    $user->number ? [__('Member number'), (string) $user->number] : null,
                    [__('Joined'), $day($user->created_at)],
                    $user->pending ? [__('Status'), __('Waiting for approval')] : null,
                    $user->removal_asked_at ? [__('Status'), __('Asked to be removed')] : null,
                ])),
            ],
            'parts' => collect($parts)->filter(fn (array $part) => $gate->allows($part[0]))
                ->map(fn (array $part) => ['label' => $part[1], 'rows' => $part[2]()->values()])->values(),
        ];
    }
}
