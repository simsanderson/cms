<?php

namespace App\Http\Controllers;

use App\Models\Form;
use App\Services\FormActions;
use App\Services\PayPal;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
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

        $rules = $names = [];

        foreach ($form->fields as $field) {
            $key = 'f.'.$field['key'];
            $names[$key] = $field['label'];
            $rules[$key] = array_merge(
                [$field['required'] ? ($field['type'] === 'checkbox' ? 'accepted' : 'required') : 'nullable'],
                match ($field['type']) {
                    'email' => ['string', 'email', 'max:254'],
                    'tel' => ['string', 'max:40', 'regex:/^[0-9+().\-\s]+$/'],
                    'textarea' => ['string', 'max:5000'],
                    'select' => [Rule::in($field['options'])],
                    'checkbox' => [],
                    default => ['string', 'max:500'],
                },
            );
        }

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
        $answers = collect($form->fields)->map(fn (array $field) => [
            'key' => $field['key'],
            'label' => $field['label'],
            'value' => $field['type'] === 'checkbox' ? (empty($sent[$field['key']]) ? __('No') : __('Yes')) : (string) ($sent[$field['key']] ?? ''),
        ])->all();

        if ($form->payment) {
            return $this->pay($request, $form, $answers, $paypal);
        }

        FormActions::after($form, $form->entries()->create(['answers' => $answers]));

        return $done();
    }

    /** Keeps the entry as not paid, and sends the buyer to PayPal. */
    private function pay(Request $request, Form $form, array $answers, PayPal $paypal)
    {
        $currency = $form->payment['currency'];
        $amount = $form->payment['amount'];

        if ($form->payment['type'] === 'choose') {
            $amount = $request->validate(
                ['amount' => ['required', 'numeric', 'min:'.$form->payment['amount'], 'max:100000', 'decimal:0,'.PayPal::decimals($currency)]],
                [], ['amount' => __('Amount')],
            )['amount'];
        }

        $failed = fn () => back()->withInput()->withErrors(['form' => __('The payment could not be started. Please try again later.')])->withFragment('form-'.$form->slug);

        if (! $paypal->configured()) {
            return $failed();
        }

        $amount = PayPal::amount((float) $amount, $currency);
        $entry = $form->entries()->create(['answers' => $answers, 'payment' => ['status' => 'unpaid', 'amount' => $amount, 'currency' => $currency, 'live' => $paypal->live()]]);

        try {
            $order = $paypal->createOrder($amount, $currency, $form->payment['description'] ?: $form->name,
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
        $entry = $form->entries()->whereNotNull('order_id')->where('order_id', (string) $request->query('token'))->firstOrFail();
        $page = redirect('/form/'.$form->slug);
        $done = fn () => $page->with('form_sent', $form->slug);

        if (in_array($entry->payment['status'], ['paid', 'pending'], true)) {
            return $done();
        }

        try {
            $payments = $paypal->capture($entry->order_id, 'capture-'.$entry->order_id);
        } catch (Throwable $e) {
            report($e);
            $payments = [];
        }

        if (! $entry->settle($payments)) {
            return $page->withErrors(['form' => __('The payment did not go through. Please try again.')])->withInput(['_form' => $form->slug]);
        }

        FormActions::after($form, $entry);

        return $done();
    }

    public function cancelled(string $slug)
    {
        Form::where('slug', $slug)->firstOrFail();

        return redirect('/form/'.$slug)->withErrors(['form' => __('The payment was cancelled. Nothing was charged.')])->withInput(['_form' => $slug]);
    }
}
