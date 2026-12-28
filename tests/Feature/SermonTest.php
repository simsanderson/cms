<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\Page;
use App\Models\Sermon;
use App\Support\Bible;

function sermon(array $more = []): Sermon
{
    return Sermon::create($more + ['title' => 'Grace', 'slug' => 'grace', 'preached_on' => '2027-01-03', 'published' => true]);
}

function recording(string $type, string $disk = 'uploads'): Media
{
    $ext = explode('/', $type)[1];

    return Media::create(['disk' => $disk, 'directory' => 'media', 'visibility' => 'public', 'name' => "one-$disk-$ext", 'path' => "media/one-$disk.$ext", 'type' => $type, 'ext' => $ext, 'size' => 1, 'title' => 'One']);
}

test('the book of a passage is found however it is written', function () {
    expect(array_map(Bible::book(...), ['John 3:16', '1 John 4', '1 Cor. 13', 'Psalm 23', 'Juan 3', 'Romanos 8:1', 'Phil 2', 'Jude 3', 'Song of Songs 2', 'Nowhere 1', '', null]))
        ->toBe([43, 62, 46, 19, 43, 45, 50, 65, 22, null, null, null]);
});

test('people filter sermons and search them, and drafts stay with staff', function () {
    sermon(['speaker' => 'Pat', 'passage' => 'John 3:16', 'series' => 'Love', 'service' => 'Sunday morning']);
    sermon(['slug' => 'b', 'title' => 'Faith', 'preached_on' => '2026-05-01', 'speaker' => 'Sam', 'passage' => 'Romans 4']);
    sermon(['slug' => 'c', 'title' => 'Unfinished', 'published' => false]);

    $this->get('/sermons')->assertOk()->assertSeeInOrder(['Grace', 'Faith'])->assertDontSee('Unfinished')->assertSee('Romans');

    foreach (['speaker=Pat', 'series=Love', 'service=Sunday+morning', 'book=43', 'year=2027', 'search=john'] as $query) {
        $this->get("/sermons?$query")->assertSee('Grace')->assertDontSee('Faith');
    }

    $this->get('/sermons?speaker[]=x&book=abc')->assertOk();
    $this->get('/sermons/c')->assertNotFound();
    $this->get('/search?q=romans')->assertSee('Faith');
    $this->actingAs(person(Role::Owner))->get('/sermons')->assertSee('Unfinished');
});

test('a sermon plays, shows its PDF, and keeps its files from being deleted', function () {
    $sound = recording('audio/mpeg');
    $notes = recording('application/pdf');
    $this->actingAs(person(Role::Owner, twoStep: true));
    $form = ['title' => 'Hope', 'preached_on' => '2027-01-10', 'published' => true, 'audio_id' => $sound->id, 'pdf_id' => $notes->id, 'video_url' => 'https://youtu.be/abcdefghijk'];

    $this->post('/admin/sermons', ['audio_id' => $notes->id] + $form)->assertSessionHasErrors('audio_id');
    $this->post('/admin/sermons', ['pdf_id' => recording('application/pdf', 'local')->id] + $form)->assertSessionHasErrors('pdf_id');
    $this->post('/admin/sermons', $form)->assertSessionHasNoErrors();

    $this->get('/sermons/hope')->assertOk()->assertSee('<audio', false)->assertSee($notes->url, false)->assertSee('youtube', false)->assertSee('Open the PDF');
    $this->delete("/admin/media/{$sound->id}");
    expect(Media::find($sound->id))->not->toBeNull();
    $this->get('/admin/sermons')->assertInertia(fn ($list) => $list->where('rows.0.cells.title', 'Hope'));
    $this->delete('/admin/sermons/'.Sermon::sole()->id);
    expect(Sermon::count())->toBe(0);
});

test('a site names the section and its fields, moves its address, and can do without the Bible', function () {
    sermon(['speaker' => 'Pat', 'passage' => 'John 3:16', 'service' => 'Sunday morning', 'series' => 'Love']);
    Page::create(['title' => 'About', 'slug' => 'about', 'published' => true]);
    $this->actingAs(person(Role::Owner, twoStep: true));
    $save = fn (array $more) => $this->post('/admin/settings/sermons', $more + ['name' => 'Episodes', 'speaker' => 'Host', 'passage_on' => false, 'service_on' => false, 'path' => 'episodes']);

    foreach (['shop', 'events', 'admin', 'about', 'a b'] as $taken) {
        $save(['path' => $taken])->assertSessionHasErrors('path');
    }

    $save([])->assertSessionHasNoErrors();
    $this->get('/episodes')->assertOk()->assertSee('Episodes')->assertSee('Host')->assertSee('Grace')->assertDontSee('John 3:16')->assertDontSee('All books')->assertDontSee('Sunday morning');
    $this->get('/episodes/grace')->assertOk()->assertSee('More in Love')->assertDontSee('John 3:16');
    $this->get('/sermons?speaker=Pat')->assertRedirect('/episodes?speaker=Pat');
    $this->get('/sermons/grace')->assertRedirect('/episodes/grace');
    $this->get('/other/grace')->assertNotFound();
    $this->get('/about')->assertOk();
    $this->get('/admin/sermons')->assertInertia(fn ($list) => $list->where('title', 'Episodes')->where('columns.2.label', 'Host'));
    $this->get('/admin/settings?tab=sermons')->assertOk();

    $save(['name' => '', 'speaker' => '', 'passage_on' => true, 'path' => ''])->assertSessionHasNoErrors();
    $this->get('/sermons')->assertOk()->assertSee('Sermons')->assertSee('John 3:16');
});
