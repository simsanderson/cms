<?php

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\Blog;
use App\Models\BlogEntry;
use App\Models\BlogFollower;
use App\Models\Media;
use App\Services\Blogs;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(fn () => $this->travelTo('2027-03-01 12:00:00'));

function blog(array $more = []): Blog
{
    return Blog::create($more + ['name' => 'Field letters', 'slug' => 'field', 'published' => true]);
}

function letter(array $more = []): array
{
    return $more + ['title' => 'March letter', 'written_on' => '2027-03-01', 'body' => '<p>Rain at last.</p><script>x()</script>', 'published' => true, 'notify' => true];
}

test('a writer writes on their own blog and nowhere else', function () {
    $writer = person(Role::Writer);
    $mine = blog(['user_id' => $writer->id]);
    $other = blog(['name' => 'Another', 'slug' => 'another']);
    $this->actingAs($writer);

    $this->get('/admin/blogs')->assertInertia(fn ($list) => $list->has('rows', 1)->where('rows.0.cells.name', 'Field letters'));
    $this->get("/admin/blogs/{$other->id}/entries")->assertForbidden();
    $this->post("/admin/blogs/{$other->id}/entries", letter())->assertForbidden();
    $this->get("/admin/blogs/{$other->id}/followers")->assertForbidden();
    $this->put("/admin/blogs/{$other->id}", ['name' => 'Taken'])->assertForbidden();
    $this->post('/admin/blogs', ['name' => 'New'])->assertForbidden();
    $this->delete("/admin/blogs/{$mine->id}")->assertForbidden();
    $this->get('/admin/pages')->assertForbidden();
    $this->get('/admin/media')->assertForbidden();

    // What an editor decides is not theirs to change.
    $this->put("/admin/blogs/{$mine->id}", ['name' => 'My letters', 'slug' => 'moved', 'published' => false, 'user_id' => null])->assertSessionHasNoErrors();
    expect($mine->fresh()->only('name', 'slug', 'published', 'user_id'))->toBe(['name' => 'My letters', 'slug' => 'field', 'published' => true, 'user_id' => $writer->id]);

    $this->actingAs(person(Role::Writer))->get('/admin/blogs')->assertForbidden();
});

test('a letter is typed or sent as a PDF, shown on the page, and its file goes when taken off', function () {
    Storage::fake('uploads');
    $writer = person(Role::Writer);
    $blog = blog(['user_id' => $writer->id]);
    $this->actingAs($writer);
    $pdf = fn () => UploadedFile::fake()->createWithContent('letter.pdf', "%PDF-1.4\n%%EOF");

    $this->post("/admin/blogs/{$blog->id}/entries", letter(['pdf' => UploadedFile::fake()->create('a.txt', 1, 'text/plain')]))->assertSessionHasErrors('pdf');
    $this->post("/admin/blogs/{$blog->id}/entries", letter(['pdf' => $pdf()]))->assertSessionHasNoErrors();
    $entry = BlogEntry::sole();
    $file = $entry->pdf;

    $this->get('/blogs')->assertOk()->assertSee('Field letters');
    $this->get('/blogs/field')->assertOk()->assertSee('March letter');
    $this->get('/blogs/field/march-letter')->assertOk()->assertSee('Rain at last.')->assertDontSee('x()', false)->assertSee('data-pdf="'.$file->url.'"', false)->assertSee('Download');
    $this->get('/search?q=rain')->assertSee('March letter');

    $this->put("/admin/blogs/{$blog->id}/entries/{$entry->id}", letter(['published' => false, 'remove_pdf' => true]))->assertSessionHasNoErrors();
    expect(Media::find($file->id))->toBeNull();
    Storage::disk('uploads')->assertMissing($file->path);
    auth()->logout();
    $this->get('/blogs/field/march-letter')->assertNotFound();
});

test('a visitor confirms before being followed by email, hears once of each letter, and can stop', function () {
    Mail::fake();
    $blog = blog();

    $this->post('/blogs/field/follow', ['email' => 'Pat@example.test'])->assertSessionHas('asked');
    $this->post('/blogs/field/follow', ['email' => 'pat@example.test']);
    $this->post('/blogs/field/follow', ['email' => 'bot@example.test', 'hp_web' => 'x']);
    Mail::assertSentCount(1);
    $token = BlogFollower::sole()->token;

    $entry = $blog->entries()->create(letter(['slug' => 'march']));
    app(Blogs::class)->send();
    Mail::assertSentCount(1);

    $this->get("/blogs/follow/$token")->assertOk();
    expect(BlogFollower::sole()->confirmed_at)->toBeNull();
    $this->post("/blogs/follow/$token")->assertRedirect('/blogs/field');

    // Those who joined after it went out are not sent it.
    $this->travelTo('2027-03-02 12:00:00');
    $blog->entries()->create(letter(['slug' => 'april', 'title' => 'April letter']));
    app(Blogs::class)->send();
    app(Blogs::class)->send();
    Mail::assertSentCount(2);
    Mail::assertSent(SiteNotice::class, fn ($mail) => str_contains($mail->heading, 'April letter') && str_contains((string) $mail->stop, $token));

    $this->post("/blogs/follow/$token/stop")->assertRedirect('/blogs/field');
    expect(BlogFollower::count())->toBe(0);
});

test('a member follows with one press and is told through their account', function () {
    Mail::fake();
    $blog = blog();
    $member = person(Role::Member);
    $this->actingAs($member)->post('/blogs/field/follow')->assertRedirect();
    expect(BlogFollower::sole()->confirmed_at)->not->toBeNull();
    $this->get('/blogs/field')->assertSee('Stop following');

    $blog->entries()->create(letter(['slug' => 'march']));
    app(Blogs::class)->send();
    Mail::assertSent(SiteNotice::class, fn ($mail) => $mail->hasTo($member->email));

    $this->post('/blogs/field/unfollow');
    expect(BlogFollower::count())->toBe(0);
});
