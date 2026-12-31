<?php

namespace App\Http\Controllers;

use App\Support\Today;
use App\Models\DiscountCode;
use App\Models\Order;
use App\Models\Registration;
use App\Models\SchoolClass;
use App\Models\Term;
use App\Models\TuitionEntry;
use App\Services\Academy;
use App\Services\Gradebook;
use App\Services\PayPal;
use App\Services\Tuition;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

    public function grades(Request $request, Gradebook $book)
    {
        $user = $request->user();
        // Classes still being taught, with the scores so far.
        $now = Registration::where('user_id', $user->id)->where('status', 'registered')
            ->whereHas('schoolClass', fn ($query) => $query->whereNull('released_at'))->with('schoolClass.course', 'schoolClass.term')->get()
            ->map(fn (Registration $place) => (object) [
                'class' => $place->schoolClass, 'items' => $book->items($place->schoolClass),
                'row' => $book->sheet($place->schoolClass, $user->id)->get($user->id),
            ])->sortBy(fn ($one) => [-$one->class->term->starts_on->timestamp, mb_strtolower($one->class->name())])->values();

        return response()->view('academy.grades', ['now' => $now, 'record' => $book->transcript($user->id), 'book' => $book])
            ->header('Cache-Control', 'private, no-store');
    }

    public function account(Request $request)
    {
        $user = $request->user();

        return response()->view('academy.tuition', [
            'balance' => Tuition::balance($user->id), 'due' => Tuition::due($user->id), 'scheduled' => Tuition::scheduled($user->id),
            'lines' => TuitionEntry::with('term')->where('user_id', $user->id)->latest()->latest('id')->get(),
            'waiting' => Order::where('user_id', $user->id)->where('status', 'waiting')->where('stock_taken', true)->whereHas('items', fn ($query) => $query->where('kind', 'tuition'))->latest('id')->first(),
            'pays' => app(PayPal::class)->configured(),
            'codes' => DiscountCode::where('tuition', true)->where('active', true)->exists(),
        ])->header('Cache-Control', 'private, no-store');
    }

    public function code(Request $request, Tuition $tuition)
    {
        $user = $request->user();
        $typed = $request->validate(['code' => ['required', 'string', 'max:40']], [], ['code' => __('Discount code')])['code'];

        if ($refused = Cache::lock("tuition:{$user->id}", 30)->block(10, fn () => $tuition->redeem($user, $typed))) {
            throw ValidationException::withMessages(['code' => $refused]);
        }

        return redirect('/academy/account')->with('academy', __('The discount is on your account.'));
    }

    public function pay(Request $request, Tuition $tuition)
    {
        $user = $request->user();
        $due = Tuition::due($user->id);
        $amount = $request->validate(['amount' => ['required', 'numeric', 'gt:0']], [], ['amount' => __('Amount')])['amount'];
        $amount = Money::keep($amount);

        if ($amount < 1 || $amount > $due) {
            throw ValidationException::withMessages(['amount' => __('Pay no more than :amount.', ['amount' => Money::show($due)])]);
        }

        $order = Cache::lock("tuition:{$user->id}", 30)->block(10, fn () => $tuition->order($user, $amount, app()->getLocale()));

        return redirect('/order/'.$order->token);
    }

    public function transcript(Request $request, Gradebook $book)
    {
        if (Tuition::held($request->user())) {
            return redirect('/academy/account')->withErrors(['amount' => __('Pay what you owe to see your transcript.')]);
        }

        return response()->view('academy.transcript', ['student' => $request->user(), 'record' => $book->transcript($request->user()->id), 'back' => url('/academy/grades')])
            ->header('Cache-Control', 'private, no-store');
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
        abort_if($place->schoolClass->term->ends_on->lt(Today::date()) || $place->schoolClass->released_at !== null, 403);
        $academy->drop($place);

        return redirect('/academy#class-'.$id)->with('academy', __('You have dropped :class.', ['class' => $place->schoolClass->name()]));
    }
}
