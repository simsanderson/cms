<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Event;
use App\Models\Form;
use App\Models\FormEntry;
use App\Models\Setting;
use App\Models\User;
use App\Services\Recurring;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SellingTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_form_is_paid_each_month_until_it_is_stopped(): void
    {
        Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);
        $state = 'ACTIVE';
        Http::fake(function ($request) use (&$state) {
            $url = $request->url();

            return match (true) {
                str_contains($url, '/oauth2/token') => Http::response(['access_token' => 't', 'expires_in' => 3600]),
                str_contains($url, '/catalogs/products') => Http::response(['id' => 'PROD-1']),
                str_contains($url, '/billing/plans') => Http::response(['id' => 'P-1']),
                str_ends_with($url, '/billing/subscriptions') => Http::response(['id' => 'I-1', 'links' => [['rel' => 'approve', 'href' => 'https://paypal.test/approve']]]),
                str_ends_with($url, '/cancel') => tap(Http::response([], 204), function () use (&$state) { $state = 'CANCELLED'; }),
                str_contains($url, '/transactions') => Http::response(['transactions' => [['status' => 'COMPLETED', 'time' => now()->toIso8601String(), 'amount_with_breakdown' => ['gross_amount' => ['value' => '10.00']]]]]),
                default => Http::response(['status' => $state, 'billing_info' => ['next_billing_time' => now()->addMonth()->toIso8601String()]]),
            };
        });
        $form = Form::create(['name' => 'Join', 'slug' => 'join', 'open' => true, 'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true]],
            'notify' => [], 'payment' => ['type' => 'fixed', 'amount' => '10.00', 'currency' => 'USD', 'every' => 'month', 'later' => false, 'description' => '']]);
        $member = User::factory()->create();

        $this->get('/form/join')->assertSee('Taken every month');
        $this->actingAs($member)->post('/form/join', ['hp_at' => Crypt::encryptString((string) (now()->timestamp - 10)), 'f' => ['name' => 'Pat']])->assertRedirect('https://paypal.test/approve');
        $this->get('/form/join/paid?subscription_id=I-1&token=x')->assertRedirect('/form/join');

        $entry = FormEntry::sole();
        $this->assertSame(['active', 'paid', $member->id], [$entry->recurring, $entry->payment['status'], $entry->user_id]);
        $this->get('/account')->assertSee('Repeating payments');
        $this->actingAs(User::factory()->create())->post('/account/repeating/'.$entry->id)->assertNotFound();
        $this->actingAs($member)->post('/account/repeating/'.$entry->id)->assertRedirect('/account');

        $this->assertSame('ended', $entry->fresh()->recurring);
        app(Recurring::class)->check($entry->fresh());
        $this->assertSame('Stopped', $entry->fresh()->paymentLabel());
    }

    public function test_a_full_date_keeps_a_list_and_the_first_who_fits_moves_up(): void
    {
        Mail::fake();
        $event = Event::create(['title' => 'Supper', 'slug' => 'supper', 'published' => true, 'audience' => 'all', 'signup' => true, 'capacity' => 2, 'party' => 5,
            'timezone' => 'UTC', 'starts_at' => now()->addWeek()->startOfHour(), 'all_day' => false]);
        $date = now()->addWeek()->toDateString();
        $send = fn (string $name, int $people) => $this->post('/events/supper/signup', ['date' => $date, 'name' => $name, 'email' => strtolower($name).'@example.test', 'people' => $people]);

        $send('Ann', 2)->assertSessionHas('signed', true);
        $send('Bo', 1)->assertSessionHas('signed', 'waiting');
        $this->assertTrue($event->signups()->where('name', 'Bo')->sole()->waiting);

        $this->post('/events/signup/'.$event->signups()->where('name', 'Ann')->sole()->token);
        $this->assertFalse($event->signups()->where('name', 'Bo')->sole()->waiting);

        $send('Cy', 2)->assertSessionHas('signed', 'waiting');
        $this->actingAs(User::factory()->create(['role' => Role::Owner]))->delete("/admin/events/{$event->id}/signups/{$event->signups()->where('name', 'Bo')->sole()->id}");
        $this->assertFalse($event->signups()->where('name', 'Cy')->sole()->waiting);
    }

    public function test_a_time_booked_is_closed_to_others_and_opens_again_when_cancelled(): void
    {
        Mail::fake();
        $this->travelTo('2027-03-01 08:00:00');
        $type = \App\Models\AppointmentType::create(['name' => 'Talk', 'minutes' => 60, 'gap' => 0, 'timezone' => 'UTC', 'days_ahead' => 7, 'notice_hours' => 1,
            'hours' => [2 => '9:00-11:00'], 'published' => true, 'shared' => true, 'members' => false]);
        $at = \Carbon\CarbonImmutable::parse('2027-03-02 09:00:00', 'UTC')->getTimestamp();

        $this->get('/book')->assertSee('Talk');
        $this->get('/book/talk')->assertSee('value="'.$at.'"', false);
        $this->post('/book/talk', ['at' => $at, 'name' => 'Ann', 'email' => 'ann@example.test'])->assertSessionHas('booked');
        $this->post('/book/talk', ['at' => $at, 'name' => 'Bo', 'email' => 'bo@example.test'])->assertSessionHasErrors('at');
        $this->get('/book/talk')->assertDontSee('value="'.$at.'"', false);

        $this->post('/book/cancel/'.\App\Models\Appointment::sole()->token);
        $this->get('/book/talk')->assertSee('value="'.$at.'"', false);

        $owner = User::factory()->create(['role' => Role::Owner]);
        $this->actingAs($owner)->get('/admin/appointments')->assertOk();
        $this->post('/admin/appointment-types', ['name' => 'Talk', 'minutes' => '30', 'timezone' => 'UTC', 'days_ahead' => '5', 'hours_1' => 'nine'])->assertSessionHasErrors('hours_1');
        $this->post('/admin/appointment-types', ['name' => 'Talk', 'minutes' => '30', 'timezone' => 'UTC', 'days_ahead' => '5', 'hours_1' => '9:00-10:00'])->assertSessionHasNoErrors();
        $this->assertSame(['talk', 'talk-2'], \App\Models\AppointmentType::orderBy('id')->pluck('slug')->all());
    }

    public function test_a_gift_card_bought_is_spent_and_comes_back_when_the_order_is_cancelled(): void
    {
        Mail::fake();
        Setting::saveGroup('paypal', ['client_id' => 'id', 'secret' => 'secret', 'mode' => 'sandbox']);
        $card = \App\Models\Product::create(['title' => 'Card', 'slug' => 'card', 'kind' => 'giftcard', 'price' => 2500, 'published' => true, 'audience' => 'all']);
        $mug = \App\Models\Product::create(['title' => 'Mug', 'slug' => 'mug', 'kind' => 'download', 'price' => 1000, 'published' => true, 'audience' => 'all']);
        $buy = function (\App\Models\Product $product) {
            $order = \App\Models\Order::create(['token' => str()->random(40), 'name' => 'Pat', 'email' => 'pat@example.test', 'language' => 'en', 'status' => 'waiting', 'currency' => 'USD', 'subtotal' => $product->price, 'shipping' => 0, 'total' => $product->price]);
            $order->items()->create(['product_id' => $product->id, 'title' => $product->title, 'kind' => $product->kind, 'price' => $product->price, 'quantity' => 1]);

            return $order;
        };

        $bought = $buy($card);
        $bought->update(['status' => 'paid']);
        $made = \App\Models\GiftCard::sole();
        $this->assertSame(2500, $made->balance);
        $this->get('/order/'.$bought->token)->assertSee($made->code);

        $order = $buy($mug);
        $this->post('/order/'.$order->token.'/gift', ['gift' => 'WRONG-CODE'])->assertSessionHasErrors('gift');
        $this->post('/order/'.$order->token.'/gift', ['gift' => strtolower($made->code)])->assertSessionHasNoErrors();
        $this->post('/order/'.$order->token.'/pay')->assertRedirect('/order/'.$order->token);

        $this->assertSame(['paid', 0, 1000], [$order->fresh()->status, $order->fresh()->total, $order->fresh()->gift_amount]);
        $this->assertSame(1500, $made->fresh()->balance);

        $order->fresh()->update(['status' => 'cancelled']);
        $this->assertSame(2500, $made->fresh()->balance);
        $bought->fresh()->update(['status' => 'cancelled']);
        $this->assertTrue($made->fresh()->void);
    }

    public function test_only_a_buyer_reviews_and_it_shows_once_approved(): void
    {
        Mail::fake();
        $product = \App\Models\Product::create(['title' => 'Mug', 'slug' => 'mug', 'kind' => 'download', 'price' => 1000, 'published' => true, 'audience' => 'all']);
        $buyer = User::factory()->create(['name' => 'Pat Lee']);
        $this->actingAs($buyer)->post('/shop/mug/review', ['stars' => 5])->assertForbidden();
        $order = \App\Models\Order::create(['token' => str()->random(40), 'user_id' => $buyer->id, 'name' => 'Pat', 'email' => $buyer->email, 'language' => 'en', 'status' => 'paid', 'currency' => 'USD', 'subtotal' => 1000, 'shipping' => 0, 'total' => 1000]);
        $order->items()->create(['product_id' => $product->id, 'title' => 'Mug', 'kind' => 'download', 'price' => 1000, 'quantity' => 1]);

        $this->post('/shop/mug/review', ['stars' => 4, 'body' => 'Holds coffee well'])->assertSessionHasNoErrors();
        auth()->logout();
        $this->get('/shop/mug')->assertDontSee('Holds coffee well');
        $this->actingAs(User::factory()->create(['role' => Role::Owner]))->post('/admin/reviews/'.\App\Models\ProductReview::sole()->id);
        $this->get('/admin/reviews')->assertOk();
        $this->get('/admin/gift-cards')->assertOk();
        auth()->logout();
        $this->get('/shop/mug')->assertSee('Holds coffee well')->assertSee('aggregateRating');
    }
}
