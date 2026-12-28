<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Order;
use App\Models\Program;
use App\Services\Enrollment;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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

            $column = $what instanceof Course ? 'course_id' : 'program_id';
            $earlier = Order::where('user_id', $user->id)->whereIn('status', ['waiting', 'held'])
                ->whereHas('items', fn ($query) => $query->where($column, $what->id))->latest('id')->first();

            // One already on its way is gone back to, so nothing is paid for twice.
            if ($earlier && ($earlier->status === 'held' || $earlier->stock_taken)) {
                return redirect('/order/'.$earlier->token);
            }

            $order = DB::transaction(function () use ($earlier, $what, $user, $column) {
                $order = $earlier ?? new Order(['token' => Str::random(40)]);
                $order->fill([
                    'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'language' => app()->getLocale(), 'status' => 'waiting',
                    'currency' => Money::currency(), 'subtotal' => $what->price, 'shipping' => 0, 'discount' => 0, 'code' => null, 'total' => $what->price, 'paypal_order' => null,
                ])->save();
                $order->items()->delete();
                $order->items()->create([
                    $column => $what->id, 'months' => $what->months, 'title' => $what->shown('title'),
                    'kind' => $what instanceof Course ? 'course' : 'program', 'price' => $what->price, 'quantity' => 1, 'taxable' => false,
                ]);

                return $order;
            });

            return redirect('/order/'.$order->token);
        });
    }
}
