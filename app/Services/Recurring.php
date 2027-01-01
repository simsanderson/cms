<?php

namespace App\Services;

use App\Models\Form;
use App\Models\FormEntry;
use App\Models\Setting;
use App\Models\User;
use App\Support\Own;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Throwable;

/**
 * A form paid by the month or the year: a membership, a retainer, a gift given again and again.
 * PayPal takes each payment until it is stopped; this site asks it what has arrived.
 */
class Recurring
{
    public function __construct(private PayPal $paypal, private Notifier $notifier) {}

    /** Where to send the buyer to agree to it. Throws when PayPal cannot be reached. */
    public function start(Form $form, FormEntry $entry): string
    {
        $payment = $entry->payment;
        $name = Own::t($form->payment['description'] ?: $form->name);
        $product = Cache::rememberForever('paypal-product:'.sha1((Setting::group('paypal')['client_id'] ?? '').($this->paypal->live() ? 'live' : 'test')), fn () => $this->paypal->createProduct(config('app.name')));
        $made = $this->paypal->createSubscription(
            $product, $name, $payment['amount'], $payment['currency'], 0,
            url("/form/{$form->slug}/paid"), url("/form/{$form->slug}/cancelled"), 'recurring-'.Str::uuid(), strtoupper($payment['every']),
        );
        $entry->forceFill(['order_id' => $made['id'], 'recurring' => 'pending'])->save();

        return $made['url'];
    }

    /** Asks PayPal how it stands. */
    public function check(FormEntry $entry): void
    {
        if ($entry->recurring === null || ! $this->paypal->configured() || ($entry->payment['live'] ?? null) !== $this->paypal->live()) {
            return;
        }

        $lock = Cache::lock('recurring:'.$entry->id, 60);

        if (! $lock->get()) {
            return;
        }

        try {
            $entry->refresh();
            $entry->forceFill(['checked_at' => now()])->save();
            $this->read($entry);
        } catch (Throwable $e) {
            report($e);
        } finally {
            $lock->release();
        }
    }

    private function read(FormEntry $entry): void
    {
        $answer = $this->paypal->subscription($entry->order_id);
        $theirs = $answer['status'] ?? null;

        if (in_array($theirs, [null, 'APPROVAL_PENDING'], true)) {
            return;
        }

        // Stopped here, but agreed to afterwards: nothing more is to be taken.
        if ($entry->recurring === 'ended' && ! in_array($theirs, ['CANCELLED', 'EXPIRED'], true)) {
            $this->paypal->cancelSubscription($entry->order_id, __('Stopped by the site'));

            return;
        }

        $from = max($entry->created_at->copy()->subDay(), now()->subMonthsNoOverflow(13));
        $all = $this->paypal->transactions($entry->order_id, $from, now());

        if (! empty($entry->payment['live'])) {
            $email = collect($entry->answers)->pluck('value')->first(fn ($value) => is_string($value) && filter_var($value, FILTER_VALIDATE_EMAIL));
            \App\Services\Money\Received::keep('form', $entry->id, $entry->user_id, $email, $entry->payment['currency'], $all);
        }

        $paid = collect($all)
            ->filter(fn (array $made) => ($made['status'] ?? null) === 'COMPLETED' && isset($made['time'])
                && (float) ($made['amount_with_breakdown']['gross_amount']['value'] ?? 0) >= (float) $entry->payment['amount'])
            ->map(fn (array $made) => Carbon::parse($made['time']))->max();

        $billing = $answer['billing_info'] ?? [];
        $ended = in_array($theirs, ['CANCELLED', 'EXPIRED'], true);
        $missed = ! $ended && ($theirs === 'SUSPENDED' || ($billing['failed_payments_count'] ?? 0) > 0);
        $first = $paid !== null && $entry->payment['status'] !== 'paid';
        $newly = $missed && empty($entry->payment['missed']);
        $over = $ended && $entry->recurring !== 'ended';

        $entry->forceFill([
            'recurring' => $ended ? 'ended' : 'active',
            'payment' => [
                'status' => $paid ? 'paid' : $entry->payment['status'], 'missed' => $missed,
                'last' => $paid?->toDateString() ?? $entry->payment['last'] ?? null,
                'next' => $ended || empty($billing['next_billing_time']) ? null : Carbon::parse($billing['next_billing_time'])->toDateString(),
            ] + $entry->payment,
        ])->save();

        $form = $entry->form;

        // Told and answered once, when the first money arrives.
        if ($first) {
            FormActions::after($form, $entry, $entry->payment['language'] ?? null);
        }

        if ($newly) {
            $this->tellStaff($form, $entry, fn () => __('A payment was missed'));
        }

        if ($over) {
            $this->tellStaff($form, $entry, fn () => __('A repeating payment has stopped'));
        }
    }

    /** Takes no more. False when PayPal would not do it just now. */
    public function stop(FormEntry $entry): bool
    {
        if (! in_array($entry->recurring, ['pending', 'active'], true)) {
            return true;
        }

        // Made with keys no longer in use: nothing can be asked about it from here.
        if (! $this->paypal->configured() || ($entry->payment['live'] ?? null) !== $this->paypal->live()) {
            return false;
        }

        try {
            if (($this->paypal->subscription($entry->order_id)['status'] ?? null) !== 'APPROVAL_PENDING') {
                $this->paypal->cancelSubscription($entry->order_id, __('Stopped by the site'));
            }
        } catch (Throwable $e) {
            // Ended already: the next look settles it.
            $this->check($entry);

            if ($entry->fresh()->recurring !== 'ended') {
                report($e);

                return false;
            }

            return true;
        }

        $entry->forceFill(['recurring' => 'ended', 'payment' => ['next' => null, 'missed' => false] + $entry->payment])->save();

        return true;
    }

    /** A few at a time, as visits come in: no scheduled task is needed on the host. */
    public function sweep(): void
    {
        if (! $this->paypal->configured()) {
            return;
        }

        $due = fn (string $state, $before) => FormEntry::where('recurring', $state)
            ->where(fn ($query) => $query->whereNull('checked_at')->orWhere('checked_at', '<', $before))
            ->orderByRaw('checked_at is not null, checked_at')->limit(5);

        $due('pending', now()->subMinutes(5))->where('created_at', '>', now()->subDays(30))->get()->each(fn (FormEntry $entry) => $this->check($entry));
        $due('active', now()->subHours(12))->get()->each(fn (FormEntry $entry) => $this->check($entry));
    }

    private function tellStaff(Form $form, FormEntry $entry, \Closure $title): void
    {
        $users = User::whereIn('id', $form->notify ?? [])->get()->filter(fn (User $user) => Gate::forUser($user)->allows('forms'));
        $addresses = $form->automations['also'] ?? [];

        if ($users->isEmpty() && ! $addresses) {
            return;
        }

        $this->notifier->send($users, $title,
            fn () => Own::t($form->name).': '.$entry->payment['amount'].' '.$entry->payment['currency']."\n".collect($entry->answers)->take(2)->pluck('value')->implode("\n"),
            url("/admin/forms/{$form->id}/entries"), $addresses, 'payments');
    }
}
