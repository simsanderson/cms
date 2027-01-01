<?php

namespace App\Http\Controllers;

use App\Models\Appointment;
use App\Models\AppointmentType;
use App\Services\Appointments;
use App\Support\Own;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** Booking a time on the public site. */
class AppointmentController extends Controller
{
    public function index(Request $request)
    {
        return view('book.index', ['types' => AppointmentType::where('published', true)->when(! $request->user(), fn ($query) => $query->where('members', false))->orderBy('name')->get()]);
    }

    public function show(Request $request, string $slug)
    {
        $type = AppointmentType::where('slug', $slug)->where('published', true)->firstOrFail();

        if ($type->members && ! $request->user()) {
            return redirect()->guest('/login');
        }

        $days = $type->open();
        $day = (string) $request->query('day');
        $day = $days->has($day) ? $day : $days->keys()->first();

        return response()->view('book.show', compact('type', 'days', 'day'))->header('Cache-Control', 'private, no-store');
    }

    public function book(Request $request, string $slug, Appointments $appointments)
    {
        $type = AppointmentType::where('slug', $slug)->where('published', true)->firstOrFail();

        if ($type->members && ! $request->user()) {
            return redirect()->guest('/login');
        }

        $back = redirect('/book/'.$type->slug);

        // A box people do not see; only a program fills it in. It is told all went well.
        if ($request->filled('hp_web')) {
            return $back->with('booked', true);
        }

        $user = $request->user();
        $data = $request->validate([
            'at' => ['required', 'integer'],
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:150'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [], ['at' => __('Time'), 'name' => __('Name'), 'email' => __('Email'), 'phone' => __('Phone')]);

        // One booking at a time, so two people cannot have the same one.
        return Cache::lock('book', 30)->block(10, function () use ($type, $data, $user, $back, $appointments) {
            $start = $type->open()->flatten()->first(fn ($one) => $one->getTimestamp() === (int) $data['at']);

            if (! $start) {
                return $back->withErrors(['at' => __('That time has just been taken. Please choose another.')])->withInput();
            }

            $email = mb_strtolower($user?->email ?? $data['email']);

            // No one fills the whole book.
            if (Appointment::where('email', $email)->where('starts_at', '>', now()->utc())->count() >= 5) {
                return $back->withErrors(['at' => __('You have several times booked already. Please cancel one first, or write to us.')])->withInput();
            }

            $one = Appointment::create([
                'appointment_type_id' => $type->id, 'user_id' => $user?->id, 'name' => $user?->name ?? $data['name'], 'email' => $email,
                'phone' => $data['phone'] ?? null, 'note' => $data['note'] ?? null, 'starts_at' => $start->utc(), 'ends_at' => $start->addMinutes($type->minutes)->utc(),
                'language' => app()->getLocale(), 'token' => Str::random(40),
                // Too close for a reminder to add anything.
                'reminded_at' => $start->lessThan(now()->addDay()) ? now() : null,
            ]);
            $appointments->booked($one->setRelation('type', $type));

            return $back->with('booked', true);
        });
    }

    /** Asked first, on a page of its own: a mail reader opening links must not cancel anything. */
    public function cancelling(string $token)
    {
        $one = Appointment::with('type')->where('token', $token)->firstOrFail();

        return response()->view('confirm-action', [
            'heading' => __('Cancel your appointment'), 'lines' => [Own::t($one->type->name), $one->when()],
            'action' => url('/book/cancel/'.$token), 'button' => __('I will not be coming'),
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function cancel(string $token, Appointments $appointments)
    {
        $one = Appointment::with('type')->where('token', $token)->firstOrFail();
        $appointments->cancelled($one, false);
        $one->delete();

        return redirect('/book/'.$one->type->slug)->with('cancelled', true);
    }
}
