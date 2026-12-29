<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Newsletter;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

function emailService(): void
{
    Setting::saveGroup('constant_contact', ['key' => 'k', 'secret' => 's', 'refresh' => 'r1', 'expires' => 0]);
    Setting::saveGroup('newsletter', ['list' => 'list-1', 'from' => 'news@paper.example', 'from_name' => 'The Paper']);
    Http::fake([
        'authz.constantcontact.com/*' => Http::response(['access_token' => 'a2', 'refresh_token' => 'r2', 'expires_in' => 3600]),
        'api.cc.email/v3/contacts/sign_up_form' => Http::response(['action' => 'created'], 201),
        'api.cc.email/v3/emails' => Http::response(['campaign_activities' => [['role' => 'primary_email', 'campaign_activity_id' => 'act-1']]], 201),
        'api.cc.email/v3/emails/*' => Http::response([]),
    ]);
}

test('a reader joins the list only by following the link sent to them', function () {
    emailService();
    Mail::fake();

    $this->post('/newsletter', ['email' => 'reader@example.test', 'name' => 'Ann'])->assertSessionHasNoErrors();
    Http::assertNothingSent();
    $link = null;
    Mail::assertSent(SiteNotice::class, function (SiteNotice $mail) use (&$link) {
        $link = str_replace('&amp;', '&', (string) preg_replace('/^.*(http\S+newsletter\/confirm\S+?)["\s<].*$/s', '$1', $mail->render()));

        return true;
    });
    parse_str((string) parse_url($link, PHP_URL_QUERY), $query);

    $this->get($link)->assertOk();
    Http::assertNothingSent();
    $this->post('/newsletter/confirm', ['t' => $query['t']])->assertSee('You are on the list.');
    Http::assertSent(fn ($request) => str_ends_with($request->url(), 'sign_up_form') && $request['email_address'] === 'reader@example.test' && $request['list_memberships'] === ['list-1']);
    expect(Setting::group('constant_contact')['refresh'])->toBe('r2');

    $this->post('/newsletter/confirm', ['t' => 'made-up'])->assertNotFound();
});

test('an email is made from posts and handed to the service once', function () {
    emailService();
    $post = Post::create(['title' => 'Bridge [[opens]]', 'slug' => 'bridge', 'published' => true, 'audience' => 'all']);
    $this->actingAs(person(Role::Editor))->post('/admin/newsletters', ['subject' => 'This week', 'post_ids' => [(string) $post->id]])->assertSessionHasNoErrors();
    $one = Newsletter::sole();

    $this->get("/admin/newsletters/{$one->id}/preview")->assertSee('/blog/bridge', false)->assertDontSee('[[opens]]', false);
    $this->post("/admin/newsletters/{$one->id}/send");
    $this->post("/admin/newsletters/{$one->id}/send");

    Http::assertSent(fn ($request) => $request->method() === 'PUT' && $request['contact_list_ids'] === ['list-1'] && str_contains($request['html_content'], '[[trackingImage]]'));
    expect(Http::recorded(fn ($request) => str_ends_with($request->url(), '/schedules')))->toHaveCount(1)
        ->and($one->refresh()->sent_at)->not->toBeNull()->and($one->remote_id)->toBe('act-1');
    $this->put("/admin/newsletters/{$one->id}", ['subject' => 'Changed', 'post_ids' => [(string) $post->id]])->assertForbidden();
});

test('without a service there is no sign-up, and only the owner sets one up', function () {
    $this->get('/newsletter')->assertNotFound();
    $this->actingAs(person(Role::Admin))->post('/admin/settings/newsletter/key', ['key' => 'x', 'secret' => 'y'])->assertForbidden();
    $this->actingAs(person(Role::Owner, twoStep: true))->post('/admin/settings/newsletter/key', ['key' => 'x', 'secret' => 'y'])->assertSessionHasNoErrors();
    $this->get('/admin/settings/newsletter/connect')->assertRedirectContains('authz.constantcontact.com');
    $this->get('/admin/settings/newsletter/connected?state=wrong&code=1')->assertForbidden();
});
