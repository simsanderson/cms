<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Comment;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_dashboard_offers_what_can_be_approved_and_a_person_has_one_page(): void
    {
        $owner = User::factory()->create(['role' => Role::Owner]);
        $post = Post::create(['title' => 'News', 'slug' => 'news', 'published' => true, 'body' => '<p>x</p>']);
        Comment::create(['post_id' => $post->id, 'name' => 'Reader', 'email' => 'reader@example.test', 'body' => 'Well said', 'approved' => false]);
        $member = User::factory()->create(['role' => Role::Member, 'name' => 'Pat Member']);

        $this->actingAs($owner)->get('/admin')->assertOk()->assertInertia(fn ($page) => $page
            ->where('answer.0.items.0.text', 'Well said')->where('answer.0.items.0.approve', '/admin/comments/1'));
        $this->get("/admin/users/{$member->id}")->assertOk()->assertInertia(fn ($page) => $page->component('person')->where('person.name', 'Pat Member')->has('parts', 5));
        $this->actingAs($member)->get("/admin/users/{$owner->id}")->assertForbidden();
    }

    public function test_staff_can_see_the_site_as_a_visitor_and_nothing_is_changed(): void
    {
        $owner = User::factory()->create(['role' => Role::Owner]);
        Page::create(['title' => 'Family only', 'slug' => 'family', 'published' => true, 'audience' => 'members', 'body' => '<p>secret words</p>']);

        $this->actingAs($owner)->get('/family')->assertOk()->assertSee('secret words')->assertSee('See as');
        $this->post('/view-as', ['as' => 'visitor'])->assertRedirect();
        $this->get('/family')->assertRedirect(url('/login'));
        $this->post('/view-as', ['as' => 'member']);
        $this->get('/family')->assertOk()->assertSee('Seeing the site as')->assertDontSee('See as');
        $this->get('/admin')->assertOk();
        $this->post('/view-as', ['as' => '']);
        $this->get('/family')->assertSee('See as');
        $this->assertSame(Role::Owner, $owner->fresh()->role);
    }

    public function test_a_member_cannot_choose_to_see_as_someone_else(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::Member]))->post('/view-as', ['as' => 'member'])->assertForbidden();
    }

    public function test_a_link_by_email_signs_in_once(): void
    {
        Mail::fake();
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => 'mail.example.test']);
        $member = User::factory()->create(['role' => Role::Member]);

        $this->post('/login/link', ['email' => 'nobody@example.test'])->assertSessionHas('status');
        Mail::assertNothingSent();
        $this->post('/login/link', ['email' => $member->email])->assertSessionHas('status');

        $link = null;
        Mail::assertSent(SiteNotice::class, function (SiteNotice $mail) use (&$link) {
            $link = collect(get_object_vars($mail))->first(fn ($value) => is_string($value) && str_contains($value, '/login/link/'));

            return true;
        });
        $path = parse_url($link, PHP_URL_PATH);

        $this->get($path)->assertOk();
        $this->assertGuest();
        $this->post($path)->assertRedirect('/account');
        $this->assertAuthenticatedAs($member);
        auth()->logout();
        $this->post($path)->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_money_counts_what_came_in_and_donations_make_a_statement(): void
    {
        $owner = User::factory()->create(['role' => Role::Owner]);
        $giver = User::factory()->create(['role' => Role::Member]);
        $form = \App\Models\Form::create(['name' => 'Give', 'slug' => 'give', 'fields' => [], 'notify' => [], 'payment' => ['type' => 'choose', 'amount' => '5', 'currency' => 'USD']]);
        $entry = $form->entries()->create(['answers' => [], 'payment' => ['status' => 'paid', 'amount' => '25.00', 'currency' => 'USD', 'live' => true]]);
        $entry->forceFill(['user_id' => $giver->id])->save();
        $test = $form->entries()->create(['answers' => [], 'payment' => ['status' => 'paid', 'amount' => '99.00', 'currency' => 'USD', 'live' => false]]);
        $test->forceFill(['user_id' => $giver->id])->save();
        $made = [['id' => 'T1', 'status' => 'COMPLETED', 'time' => now()->toIso8601String(), 'amount_with_breakdown' => ['gross_amount' => ['value' => '10.00']]]];
        \App\Services\Money\Received::keep('form', $entry->id, $giver->id, null, 'USD', $made);
        \App\Services\Money\Received::keep('form', $entry->id, $giver->id, null, 'USD', $made);

        $this->actingAs($owner)->get('/admin/money')->assertOk()->assertInertia(fn ($page) => $page
            ->component('money')->where('tables.0.total', fn (string $total) => str_contains($total, '35')));
        $this->assertStringContainsString('25.00', $this->get('/admin/money/download')->assertOk()->streamedContent());
        $this->actingAs($giver)->get('/account/donations')->assertOk()->assertSee('35')->assertDontSee('99');
        $this->get('/account')->assertSee('My donations');
        $this->get('/admin/money')->assertForbidden();
    }

    public function test_someone_can_be_checked_in_at_an_event(): void
    {
        $owner = User::factory()->create(['role' => Role::Owner]);
        $event = \App\Models\Event::create(['title' => 'Supper', 'slug' => 'supper', 'published' => true, 'audience' => 'all', 'timezone' => 'UTC', 'starts_at' => now()->addDay(), 'signup' => true]);
        $one = $event->signups()->create(['name' => 'Guest', 'email' => 'guest@example.test', 'people' => 1, 'starts_at' => now()->addDay(), 'token' => str_repeat('a', 40), 'language' => 'en']);

        $this->actingAs($owner)->post("/admin/events/{$event->id}/signups/{$one->id}/check-in")->assertRedirect();
        $this->assertNotNull($one->fresh()->checked_in_at);
        $this->post("/admin/events/{$event->id}/signups/{$one->id}/check-in");
        $this->assertNull($one->fresh()->checked_in_at);
    }

    public function test_a_cart_left_behind_is_kept_and_reminded_of_once(): void
    {
        Mail::fake();
        \App\Models\Setting::saveGroup('reminders', ['cart' => true, 'low_stock' => 2]);
        $member = User::factory()->create(['role' => Role::Member]);
        $product = \App\Models\Product::create(['title' => 'Mug', 'slug' => 'mug', 'price' => 900, 'published' => true, 'audience' => 'all', 'kind' => 'physical', 'stock' => 5]);

        $this->actingAs($member);
        \App\Support\Cart::put($product->id.':0', 2);
        $this->assertSame(1, \App\Models\SavedCart::where('user_id', $member->id)->count());

        app(\App\Services\CartReminders::class)->send();
        Mail::assertNothingSent();
        $this->travel(2)->days();
        app(\App\Services\CartReminders::class)->send();
        app(\App\Services\CartReminders::class)->send();
        Mail::assertSent(SiteNotice::class, 1);

        \App\Support\Cart::put($product->id.':0', 0);
        $this->assertSame(0, \App\Models\SavedCart::count());
    }

    public function test_lists_built_outside_the_list_controller_carry_what_the_screen_needs(): void
    {
        // The screen defaults the rest; these are the ones it cannot do without.
        $page = file_get_contents(resource_path('js/pages/list.tsx'));
        $this->assertStringContainsString('headerActions = [], filters = [], bulk = []', $page);
    }
}
