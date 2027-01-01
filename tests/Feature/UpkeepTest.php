<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Page;
use App\Models\Setting;
use App\Models\User;
use App\Services\LinkCheck;
use App\Support\FirstSteps;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class UpkeepTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): User
    {
        return User::factory()->create(['role' => Role::Owner]);
    }

    public function test_a_page_set_for_later_goes_out_when_its_time_comes(): void
    {
        $this->actingAs($this->owner())->post('/admin/pages', ['title' => 'Soon', 'slug' => 'soon', 'published' => false, 'publish_at' => now()->addDay()->toIso8601String()])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('/soon')->assertNotFound();
        $this->travel(2)->days();
        $this->get('/soon')->assertOk();

        $page = Page::where('slug', 'soon')->first();
        $this->assertTrue($page->published);
        $this->assertNull($page->publish_at);
    }

    public function test_links_that_lead_nowhere_are_found(): void
    {
        Page::create(['title' => 'Draft', 'slug' => 'draft', 'published' => false]);
        Page::create(['title' => 'Home', 'slug' => 'home', 'published' => true,
            'body' => '<a href="/missing">a</a> <a href="/draft">b</a> <a href="/home">c</a> <a href="/shop">d</a> <a href="/blog/nope">e</a> <a href="mailto:a@example.test">f</a>',
            'blocks' => null]);
        Page::create(['title' => 'Blocks', 'slug' => 'blocks', 'published' => true,
            'blocks' => [['id' => 'abcdefgh', 'type' => 'buttons', 'style' => [], 'props' => ['items' => [['label' => 'x', 'url' => 'https://gone.example.org/x']]]]]]);

        $found = $this->actingAs($this->owner())->postJson('/admin/broken-links/find')->assertOk()->json();

        $this->assertEqualsCanonicalizing(['/missing', '/draft', '/blog/nope'], array_column($found['broken'], 'address'));
        $this->assertSame(['https://gone.example.org/x'], array_column($found['others'], 'address'));
    }

    public function test_only_addresses_on_the_site_are_asked_about_and_never_inside_ones(): void
    {
        Http::fake();
        // Not one that was found.
        $this->actingAs($this->owner())->postJson('/admin/broken-links/ask', ['addresses' => ['http://127.0.0.1/x']])->assertOk()->assertExactJson(['answers' => []]);
        $this->assertSame('unsure', app(LinkCheck::class)->away('http://127.0.0.1/x')['state']);
        Http::assertNothingSent();
    }

    public function test_the_owner_downloads_a_backup_after_giving_the_password(): void
    {
        Storage::fake('uploads');
        Storage::fake('local');
        Storage::disk('uploads')->put('picture.jpg', 'x');
        $owner = $this->owner();
        Page::create(['title' => "O'Brien", 'slug' => 'kept', 'published' => true]);

        $this->actingAs($owner)->postJson('/admin/settings/backup/database', ['password' => 'wrong'])->assertJsonValidationErrors('password');
        $url = $this->actingAs($owner)->postJson('/admin/settings/backup/database', ['password' => 'password'])->assertOk()->json('url');

        $inside = function (string $url, string $name) use ($owner) {
            $response = $this->actingAs($owner)->get($url)->assertOk();
            $zip = new ZipArchive;
            $zip->open($response->baseResponse->getFile()->getPathname());
            $found = $zip->getFromName($name);
            $zip->close();

            return $found;
        };

        $sql = $inside($url, 'database.sql');
        $this->assertStringContainsString('CREATE TABLE "pages"', $sql);
        $this->assertStringContainsString("'O''Brien'", $sql);

        $url = $this->actingAs($owner)->postJson('/admin/settings/backup/files', ['password' => 'password'])->json('url');
        $this->assertSame('x', $inside($url, 'uploads/picture.jpg'));

        $this->actingAs(User::factory()->create(['role' => Role::Admin]))->postJson('/admin/settings/backup/files', ['password' => 'password'])->assertForbidden();
        $this->actingAs($owner)->get('/admin/settings/backup/files')->assertForbidden();
    }

    public function test_the_first_steps_are_listed_until_put_away(): void
    {
        $owner = $this->owner();
        $this->actingAs($owner);

        $this->assertNotSame([], FirstSteps::for($owner));
        $this->post('/admin/checklist/hide')->assertRedirect();
        $this->assertSame([], FirstSteps::for($owner));
        $this->assertTrue(Setting::group('checklist')['hidden']);
    }
}
