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
}
