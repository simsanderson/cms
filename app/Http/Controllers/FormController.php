<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\Cache;
use App\Models\Form;
use App\Services\FormActions;
use App\Services\PayPal;
use App\Services\Recurring;
use App\Support\Own;
use App\Support\Questions;
use App\Support\Uploads;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** A form on the public site, and what visitors send through it. */
class FormController extends Controller
{
    /** Quicker than this, after the form was shown, is not a person. */
    private const SECONDS = 3;

    public function show(string $slug)
    {
        return view('forms.show', ['form' => Form::where('slug', $slug)->where('open', true)->firstOrFail()]);
    }

    public function send(Request $request, string $slug, PayPal $paypal)
    {
        $form = Form::where('slug', $slug)->where('open', true)->firstOrFail();
        $done = fn () => back()->with('form_sent', $form->slug)->withFragment('form-'.$form->slug);

        // A box no person can see: whatever fills it is told all went well.
        if (filled($request->input('hp_web'))) {
            return $done();
        }

        if ($form->members && ! $request->user()) {
            return redirect()->guest('/login');
        }

        // Saving for later asks nothing of what is filled in so far.
        if ($form->members && $form->drafts && $request->has('save_draft')) {
            $form->keepDraft($request->user(), (array) $request->input('f', []));

            return back()->with('form_saved', $form->slug)->withFragment('form-'.$form->slug);
        }

        [$rules, $names] = Questions::answering($form->fields);

        $validator = Validator::make($request->all(), $rules, [], $names);

        $validator->after(function ($validator) use ($request) {
            try {
                $shown = (int) Crypt::decryptString((string) $request->input('hp_at'));
            } catch (DecryptException) {
                $shown = 0;
            }

            if ($shown === 0 || now()->timestamp - $shown < self::SECONDS) {
                $validator->errors()->add('form', __('That was very quick. Please send it again.'));
            }
        });

        if ($validator->fails()) {
            throw (new ValidationException($validator))->redirectTo(url()->previous().'#form-'.$form->slug);
        }

        $sent = $validator->validated()['f'] ?? [];
        $answers = Questions::answers($form->fields, $sent);

        // Nothing comes to nothing: it is taken like any other entry.
        $owed = $form->payment && ($form->payment['type'] !== 'count' || $form->total($sent) > 0);

        $every = $owed ? match ($form->payment['every'] ?? null) {
            'month', 'year' => $form->payment['every'],
            // The giver says which.
            'ask' => in_array($request->input('every'), ['month', 'year'], true) ? $request->input('every') : null,
            default => null,
        } : null;

        // Where paying later is offered, it is also what happens while PayPal is not set up.
        if ($owed && ! $every && ! empty($form->payment['later']) && ($request->input('when') === 'later' || ! $paypal->configured())) {
            $amount = match ($form->payment['type']) {
                'count' => $form->total($sent),
                'choose' => (float) $this->chosen($request, $form),
                default => (float) $form->payment['amount'],
            };
            $owing = ['status' => 'later', 'amount' => PayPal::amount($amount, $form->payment['currency']), 'currency' => $form->payment['currency'], 'live' => true];
            FormActions::after($form, $form->entries()->create(['answers' => Uploads::keep($answers), 'payment' => $owing]));
            $form->forgetDraft($request->user());

            return $done();
        }

        if ($owed) {
            return $this->pay($request, $form, $answers, $paypal, $sent, $every);
        }

        FormActions::after($form, $form->entries()->create(['answers' => Uploads::keep($answers)]));
        $form->forgetDraft($request->user());

        return $done();
    }

    /** Keeps the entry as not paid, and sends the buyer to PayPal. */
    /** The amount they chose to give, at least what the form asks. */
    private function chosen(Request $request, Form $form): string
    {
        return (string) $request->validate(
            ['amount' => ['required', 'numeric', 'min:'.$form->payment['amount'], 'max:100000', 'decimal:0,'.PayPal::decimals($form->payment['currency'])]],
            [], ['amount' => __('Amount')],
        )['amount'];
    }

    private function pay(Request $request, Form $form, array $answers, PayPal $paypal, array $sent, ?string $every)
    {
        $currency = $form->payment['currency'];
        $amount = $form->payment['type'] === 'count' ? $form->total($sent) : $form->payment['amount'];

        if ($form->payment['type'] === 'choose') {
            $amount = $this->chosen($request, $form);
        }

        $failed = fn () => back()->withInput()->withErrors(['form' => __('The payment could not be started. Please try again later.')])->withFragment('form-'.$form->slug);

        if (! $paypal->configured()) {
            return $failed();
        }

        $amount = PayPal::amount((float) $amount, $currency);
        $entry = $form->entries()->create(['answers' => Uploads::keep($answers), 'payment' => ['status' => 'unpaid', 'amount' => $amount, 'currency' => $currency, 'live' => $paypal->live(), 'language' => app()->getLocale()] + ($every ? ['every' => $every] : [])]);
        $entry->forceFill(['user_id' => $request->user()?->id])->save();

        if ($every) {
            try {
                return redirect()->away(app(Recurring::class)->start($form, $entry));
            } catch (Throwable $e) {
                report($e);
                $entry->delete();

                return $failed();
            }
        }

        try {
            $order = $paypal->createOrder($amount, $currency, Own::t($form->payment['description'] ?: $form->name),
                url("/form/{$form->slug}/paid"), url("/form/{$form->slug}/cancelled"), 'order-'.Str::uuid());
        } catch (Throwable $e) {
            report($e);
            $entry->delete();

            return $failed();
        }

        $entry->update(['order_id' => $order['id']]);

        return redirect()->away($order['url']);
    }

    /** PayPal sends the buyer back here once they approve; only now is the money taken. */
    public function paid(Request $request, string $slug, PayPal $paypal)
    {
        $form = Form::where('slug', $slug)->firstOrFail();
        // A payment taken again each month comes back under its subscription's own number.
        $theirs = (string) ($request->query('subscription_id') ?: $request->query('token'));
        $entry = $form->entries()->whereNotNull('order_id')->where('order_id', $theirs)->firstOrFail();
        $page = redirect('/form/'.$form->slug);
        $done = fn () => $page->with('form_sent', $form->slug);

        if ($entry->recurring !== null) {
            app(Recurring::class)->check($entry);
            $form->forgetDraft($request->user());

            return $done();
        }

        // One request at a time for an entry, or a double load would tell everyone twice.
        $lock = Cache::lock('paid:'.$entry->id, 60);

        if (! $lock->get()) {
            return $done();
        }

        defer(fn () => $lock->release(), always: true);
        $entry->refresh();

        if (in_array($entry->payment['status'], ['paid', 'pending'], true)) {
            return $done();
        }

        try {
            $payments = $paypal->capture($entry->order_id, 'capture-'.$entry->order_id);
        } catch (Throwable $e) {
            report($e);

            // The answer may have been lost after the money moved, so ask what happened.
            try {
                $payments = $paypal->order($entry->order_id);
            } catch (Throwable $again) {
                report($again);

                return $page->withErrors(['form' => __('We could not confirm the payment. Please do not pay again; we will check it.')])->withInput(['_form' => $form->slug]);
            }
        }

        if (! $entry->settle($payments)) {
            return $page->withErrors(['form' => __('The payment did not go through. Please try again.')])->withInput(['_form' => $form->slug]);
        }

        FormActions::after($form, $entry);
        $form->forgetDraft($request->user());

        return $done();
    }

    public function cancelled(string $slug)
    {
        Form::where('slug', $slug)->firstOrFail();

        return redirect('/form/'.$slug)->withErrors(['form' => __('The payment was cancelled. Nothing was charged.')])->withInput(['_form' => $slug]);
    }
}
