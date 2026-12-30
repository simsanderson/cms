<?php

use App\Enums\Role;
use App\Models\Enrollment;
use App\Models\Order;
use App\Models\PaymentPlan;
use App\Models\Program;
use App\Models\Setting;
use App\Services\PaymentPlans;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use App\Mail\SiteNotice;

/** A stand-in for PayPal whose answers the test changes as time passes. */
function paypalPlans(): object
{
    $paypal = (object) ['status' => 'APPROVAL_PENDING', 'taken' => 0, 'failed' => 0, 'cancelled' => 0, 'made' => null];
    Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);

    Http::fake(function ($request) use ($paypal) {
        $url = $request->url();

        if (str_contains($url, 'oauth2/token')) {
            return Http::response(['access_token' => 't', 'expires_in' => 3600]);
        }

        if (str_contains($url, '/catalogs/products')) {
            return Http::response(['id' => 'PROD-1']);
        }

        if (str_contains($url, '/billing/plans')) {
            $paypal->made = $request->data();

            return Http::response(['id' => 'P-1']);
        }

        if (str_ends_with($url, '/billing/subscriptions')) {
            return Http::response(['id' => 'I-1', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/approve']]]);
        }

        if (str_contains($url, '/transactions')) {
            return Http::response(['transactions' => array_fill(0, $paypal->taken, ['status' => 'COMPLETED', 'amount_with_breakdown' => ['gross_amount' => ['value' => '110.00']]])]);
        }

        if (str_ends_with($url, '/cancel')) {
            $paypal->cancelled++;
            $paypal->status = 'CANCELLED';

            return Http::response(null, 204);
        }

        return Http::response(['status' => $paypal->status, 'billing_info' => ['failed_payments_count' => $paypal->failed]]);
    });

    return $paypal;
}

function certificate(array $more = []): Program
{
    return Program::create($more + ['title' => 'Certificate', 'slug' => 'certificate', 'audience' => 'all', 'published' => true, 'price' => 100000, 'payments' => 10, 'payment_amount' => 11000]);
}

test('a program is paid in set payments: the first lets them in, a missed one tells and locks nothing', function () {
    Mail::fake();
    $paypal = paypalPlans();
    certificate();
    $this->get('/programs/certificate')->assertSee('10 monthly payments of');

    $member = person(Role::Member);
    $this->actingAs($member)->post('/programs/certificate/enroll');
    $order = Order::sole();
    $this->get('/order/'.$order->token)->assertSee('Pay it all with PayPal')->assertSee('Pay in 10 monthly payments of');
    $this->post("/order/{$order->token}/pay", ['how' => 'parts'])->assertRedirect('https://paypal.test/approve');
    expect($paypal->made['billing_cycles'][0]['total_cycles'])->toBe(10)
        ->and($paypal->made['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'])->toBe('110.00')
        ->and(Enrollment::count())->toBe(0);

    // Agreed, and the first one taken.
    $paypal->status = 'ACTIVE';
    $paypal->taken = 1;
    $this->get("/order/{$order->token}/plan")->assertRedirect('/order/'.$order->token);
    $plan = PaymentPlan::sole();
    expect($order->fresh()->status)->toBe('paid')->and($plan->paid)->toBe(1)->and(Enrollment::sole()->user_id)->toBe($member->id);
    $this->get('/order/'.$order->token)->assertSee('1 of 10 payments made');
    $this->get('/account')->assertSee('1 of 10 payments of');
    // Pressed again, no second set is started.
    $this->post("/order/{$order->token}/pay", ['how' => 'parts']);
    expect(PaymentPlan::count())->toBe(1);

    Mail::fake();
    $editor = person(Role::Editor);
    $paypal->failed = 1;
    app(PaymentPlans::class)->check($plan);
    app(PaymentPlans::class)->check($plan);
    Mail::assertSent(SiteNotice::class, 2);
    expect($plan->fresh()->missed_at)->not->toBeNull()->and(Enrollment::running()->count())->toBe(1);

    $this->actingAs($editor)->get('/admin/payment-plans')->assertOk()->assertSee('A payment was missed');

    // Staff decide to end it: nothing more is taken.
    $this->delete('/admin/enrollments/'.Enrollment::sole()->id);
    expect($paypal->cancelled)->toBe(1)->and($plan->fresh()->status)->toBe('cancelled')->and(Enrollment::running()->count())->toBe(0);
});

test('a cancelled order stops the payments, and set payments need a price and both numbers', function () {
    Mail::fake();
    $paypal = paypalPlans();
    certificate();
    $this->actingAs(person(Role::Member))->post('/programs/certificate/enroll');
    $order = Order::sole();
    $this->post("/order/{$order->token}/pay", ['how' => 'parts']);
    $paypal->status = 'ACTIVE';
    $paypal->taken = 10;
    app(PaymentPlans::class)->sweep();
    expect(PaymentPlan::sole()->status)->toBe('done')->and($paypal->cancelled)->toBe(0);

    PaymentPlan::sole()->update(['status' => 'active', 'paid' => 1]);
    $order->fresh()->update(['status' => 'cancelled']);
    expect($paypal->cancelled)->toBe(1)->and(Enrollment::running()->count())->toBe(0);

    $this->actingAs(person(Role::Editor));
    $form = ['title' => 'Masters', 'slug' => 'masters', 'audience' => 'all', 'published' => true, 'courses' => []];
    $this->post('/admin/programs', $form + ['price' => '', 'payments' => 6, 'payment_amount' => '10'])->assertSessionHasErrors('payments');
    $this->post('/admin/programs', $form + ['price' => '50', 'payments' => 6])->assertSessionHasErrors('payment_amount');
    $this->post('/admin/programs', $form + ['price' => '50', 'payments' => 6, 'payment_amount' => '10'])->assertSessionHasNoErrors();
    expect(Program::where('slug', 'masters')->sole()->payment_amount)->toBe(1000);
});

test('a code can set how many payments there are, each of the usual amount', function () {
    $paypal = paypalPlans();
    certificate();
    App\Models\DiscountCode::create(['code' => 'EIGHT', 'amount' => 12000, 'payments' => 8, 'active' => true]);

    $this->actingAs(person(Role::Member))->post('/programs/certificate/enroll', ['code' => 'EIGHT']);
    $order = Order::sole();
    $order->update(['code' => 'EIGHT', 'discount' => 12000, 'total' => $order->subtotal - 12000]);

    expect(app(PaymentPlans::class)->offer($order->fresh('items')))->toBe(['count' => 8, 'amount' => 11000]);
});
