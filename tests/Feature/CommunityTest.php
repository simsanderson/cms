<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Comment;
use App\Models\Event;
use App\Models\Post;
use App\Models\Sermon;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommunityTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_series_is_a_podcast_of_what_has_sound(): void
    {
        Sermon::create(['title' => 'With sound', 'slug' => 'a', 'series' => 'Hope', 'audio_url' => 'https://example.test/a.mp3', 'published' => true, 'preached_on' => '2027-01-03']);
        Sermon::create(['title' => 'Only words', 'slug' => 'b', 'series' => 'Hope', 'published' => true, 'preached_on' => '2027-01-02']);
        Sermon::create(['title' => 'Other series', 'slug' => 'c', 'series' => 'Joy', 'audio_url' => 'https://example.test/c.mp3', 'published' => true, 'preached_on' => '2027-01-01']);

        $this->get('/sermons/feed?series=Hope')->assertOk()->assertHeader('Content-Type', 'application/rss+xml; charset=utf-8')
            ->assertSee('<enclosure url="https://example.test/a.mp3"', false)->assertDontSee('Only words')->assertDontSee('Other series');
        $this->get('/sermons/feed')->assertSee('Other series');
        $this->get('/sermons')->assertSee('Follow in a podcast app');
    }

    public function test_the_calendar_shows_a_month(): void
    {
        Event::create(['title' => 'Supper', 'slug' => 'supper', 'published' => true, 'audience' => 'all', 'timezone' => 'UTC', 'starts_at' => '2027-03-09 18:00:00', 'all_day' => false]);

        $this->get('/events?view=month&month=2027-03')->assertOk()->assertSee('March 2027')->assertSee('Supper');
        $this->get('/events?view=month&month=2027-05')->assertSee('Nothing is on this month.')->assertDontSee('Supper');
        $this->get('/events?view=month&month=nonsense')->assertOk();
    }

    public function test_a_comment_waits_for_approval_where_comments_are_on(): void
    {
        Mail::fake();
        Post::create(['title' => 'First', 'slug' => 'first', 'published' => true, 'audience' => 'all']);
        Post::create(['title' => 'Second', 'slug' => 'second', 'published' => true, 'audience' => 'all']);
        $send = fn () => $this->post('/blog/first/comment', ['name' => 'Ann', 'email' => 'ann@example.test', 'body' => 'Good to read']);

        $this->get('/blog/first')->assertSee('Read next')->assertSee('Second')->assertDontSee('id="comments"', false);
        $send()->assertNotFound();

        $owner = User::factory()->create(['role' => Role::Owner]);
        $this->actingAs($owner)->post('/admin/settings/community', ['comments' => true, 'guests' => true, 'directory' => false])->assertSessionHasNoErrors();
        auth()->logout();
        $send()->assertSessionHas('commented');
        $this->get('/blog/first')->assertDontSee('Good to read');

        $this->actingAs($owner)->get('/admin/comments')->assertOk();
        $this->post('/admin/comments/'.Comment::sole()->id);
        auth()->logout();
        $this->get('/blog/first')->assertSee('Good to read')->assertDontSee('ann@example.test');
    }

    public function test_only_those_who_choose_are_listed_and_each_may_take_their_data(): void
    {
        Mail::fake();
        Setting::saveGroup('community', ['directory' => true]);
        $me = User::factory()->create(['name' => 'Listed Person']);
        User::factory()->create(['name' => 'Quiet Person']);
        User::factory()->create(['name' => 'Shy Address', 'email' => 'shy@example.test'])->forceFill(['listed' => true])->save();

        $this->get('/member-directory')->assertRedirect();
        $this->actingAs($me)->post('/account/listing', ['listed' => 1, 'about' => 'I bake'])->assertRedirect();
        $this->get('/member-directory')->assertSee('Listed Person')->assertSee('I bake')->assertDontSee('Quiet Person')->assertSee('Shy Address')->assertDontSee('shy@example.test');

        $data = $this->get('/account/data')->assertOk()->streamedContent();
        $this->assertStringContainsString($me->email, $data);
        $this->assertStringNotContainsString('password', $data);
        $this->assertStringNotContainsString('Quiet Person', $data);

        $this->post('/account/removal')->assertRedirect();
        $this->assertNotNull($me->fresh()->removal_asked_at);
        $this->assertFalse((bool) $me->fresh()->listed);
    }
}
