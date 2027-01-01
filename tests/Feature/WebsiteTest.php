<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Media;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\FileAccess;
use App\Services\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WebsiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_large_picture_is_offered_smaller_and_the_copies_go_when_it_is_kept_for_members(): void
    {
        Storage::fake('uploads', ['url' => '/uploads']);
        Storage::fake('local');
        $media = app(MediaLibrary::class)->add(UploadedFile::fake()->image('big.jpg', 2000, 1000));
        Page::create(['title' => 'Big', 'slug' => 'big', 'published' => true, 'body' => '<img src="'.$media->url.'" alt="">']);
        $small = 'sizes/'.pathinfo($media->path, PATHINFO_FILENAME).'-640.webp';

        $this->get('/big')->assertOk()->assertSee('-640.webp 640w', false)->assertSee(' 2000w', false);
        Storage::disk('uploads')->assertExists($small);

        app(FileAccess::class)->set(Media::find($media->id), 'members');
        Storage::disk('uploads')->assertMissing($small);
    }

    public function test_a_page_has_its_own_search_wording(): void
    {
        $page = Page::create(['title' => 'About', 'slug' => 'about', 'published' => true, 'body' => '<p>Words on the page.</p>']);
        $this->actingAs(User::factory()->create(['role' => Role::Editor]))
            ->put("/admin/pages/{$page->id}", ['title' => 'About', 'slug' => 'about', 'published' => true, 'search_title' => 'About our shop', 'search_description' => 'Who we are.'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/about')->assertSee('<title>About our shop', false)->assertSee('<meta name="description" content="Who we are.">', false);
    }

    public function test_counting_waits_for_agreement_where_a_notice_is_shown(): void
    {
        Page::create(['title' => 'About', 'slug' => 'about', 'published' => true]);
        Setting::saveGroup('statistics', ['number' => 'G-ABC12345']);

        $this->get('/about')->assertSee('G-ABC12345', false)->assertDontSee('cookie-notice');

        $this->actingAs(User::factory()->create(['role' => Role::Owner]))->post('/admin/settings/cookies', ['on' => true, 'text' => 'May we count you?', 'link' => '/privacy'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/about')->assertDontSee('G-ABC12345', false)->assertSee('May we count you?');
        $this->withUnencryptedCookie('consent', 'all')->get('/about')->assertSee('G-ABC12345', false)->assertDontSee('May we count you?');
        $this->withUnencryptedCookie('consent', 'needed')->get('/about')->assertDontSee('G-ABC12345', false)->assertDontSee('May we count you?');
    }
}
