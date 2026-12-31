<?php

use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Services\WordPressImport;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    Storage::fake('local');
});

function oldSite(): void
{
    $old = 'https://old.example';
    $picture = imagecreatetruecolor(40, 40);
    ob_start();
    imagepng($picture);
    $png = ob_get_clean();
    $resources = '<p>Handouts for members of the group.</p><p><a href="'.$old.'/wp-content/uploads/guide.pdf">Guide</a></p>';

    Http::fake(function (Request $request) use ($old, $png, $resources) {
        $url = $request->url();
        $signed = $request->hasHeader('Authorization');

        return match (true) {
            str_ends_with($url, 'photo.png') => Http::response($png),
            str_ends_with($url, 'guide.pdf') => Http::response("%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF"),
            str_contains($url, 'wp/v2/media') => Http::response([
                ['source_url' => "$old/wp-content/uploads/photo.png", 'alt_text' => 'A photo', 'title' => ['rendered' => 'Photo']],
                ['source_url' => "$old/wp-content/uploads/guide.pdf", 'alt_text' => '', 'title' => ['rendered' => 'Guide']],
            ]),
            str_contains($url, 'wp/v2/settings') => Http::response(['page_on_front' => 1]),
            str_contains($url, 'wp/v2/posts') => Http::response([]),
            str_contains($url, 'wp/v2/menus?') => Http::response([['id' => 5, 'name' => 'Primary Menu', 'locations' => ['main_menu']]]),
            str_contains($url, 'wp/v2/menu-items') => Http::response([
                ['id' => 10, 'title' => ['rendered' => 'About'], 'parent' => 0, 'url' => "$old/about/", 'menu_order' => 1, 'object' => 'page', 'object_id' => 2],
                ['id' => 11, 'title' => ['rendered' => 'Store'], 'parent' => 10, 'url' => "$old/shop/", 'menu_order' => 2, 'object' => 'custom', 'object_id' => 0],
                ['id' => 12, 'title' => ['rendered' => 'Log Out'], 'parent' => 11, 'url' => "$old/wp-login.php?action=logout", 'menu_order' => 3, 'object' => 'custom', 'object_id' => 0],
            ]),
            str_contains($url, 'wp/v2/pages') => Http::response([
                ['id' => 1, 'slug' => 'home-old', 'link' => "$old/", 'title' => ['rendered' => 'Welcome'], 'content' => ['rendered' => '<div class="elementor"><div data-x="1"><h2>Hello</h2><img src="'.$old.'/wp-content/uploads/photo-20x20.png" srcset="x 1w"><a href="'.$old.'/about/">More</a><form><input></form><script>bad()</script></div></div>']],
                ['id' => 2, 'slug' => 'about', 'link' => "$old/about/", 'title' => ['rendered' => 'About &amp; us'], 'content' => ['rendered' => '<p>Who we are.</p><iframe src="'.$old.'/viewer.html?file='.urlencode("$old/wp-content/uploads/guide.pdf").'"></iframe>']],
                ['id' => 3, 'slug' => 'resources', 'link' => "$old/resources/", 'title' => ['rendered' => 'Resources'], 'content' => ['rendered' => $signed ? $resources : '<p>Sign in.</p>']],
                ['id' => 4, 'slug' => 'cart', 'link' => "$old/cart/", 'title' => ['rendered' => 'Cart'], 'content' => ['rendered' => '']],
            ]),
            default => Http::response('', 404),
        };
    });
}

test('files, pages and menus come over, pointing at each other here', function () {
    oldSite();
    $this->artisan('cms:import-wordpress', ['address' => 'https://old.example', '--user' => 'them'])
        ->expectsQuestion('Application password on the old site', 'secret')->assertSuccessful();

    $photo = Media::where('type', 'image/png')->sole();
    $home = Page::where('is_home', true)->sole();
    expect($home->title)->toBe('Welcome')->and($home->body)->toContain('<h2>Hello</h2>', 'src="'.$photo->url.'"', 'href="/about"')
        ->not->toContain('elementor', 'srcset', 'data-x', '<form', 'bad()');
    expect(Page::where('slug', 'about')->sole()->title)->toBe('About & us')->and(Page::where('slug', 'cart')->exists())->toBeFalse();

    // Held back from visitors there, so for members here, the file with it.
    $guide = Media::where('type', 'application/pdf')->sole();
    expect(Page::where('slug', 'resources')->sole()->audience)->toBe('members')->and($home->audience)->toBe('all');
    // It is linked from a public page too, so it stays open.
    expect($guide->disk)->toBe('uploads');

    $links = MenuItem::where('location', 'header')->orderBy('position')->get();
    expect($links->pluck('label')->all())->toBe(['About', 'Store', 'Log Out'])
        ->and($links[0]->page_id)->toBe(Page::where('slug', 'about')->value('id'))
        ->and($links[1]->url)->toBe('/shop')->and($links[2]->url)->toBe('#account')
        ->and($links[2]->parent_id)->toBe($links[0]->id);

    // Again: nothing twice, and a page changed here is left alone.
    $home->update(['body' => 'Mine now']);
    $this->artisan('cms:import-wordpress', ['address' => 'https://old.example', '--user' => 'them'])
        ->expectsQuestion('Application password on the old site', 'secret')->assertSuccessful();
    expect(Media::count())->toBe(2)->and(Page::count())->toBe(3)->and($home->fresh()->body)->toBe('Mine now');
});

test('a password is never sent over an open line', function () {
    Http::fake();

    expect(fn () => app(WordPressImport::class)->from('http://old.example', 'them', 'secret'))->toThrow(RuntimeException::class);
    Http::assertNothingSent();
});
