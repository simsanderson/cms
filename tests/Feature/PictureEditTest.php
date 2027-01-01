<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\Media;
use App\Models\User;
use App\Services\MediaLibrary;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PictureEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_picture_is_turned_and_cropped_and_brought_back(): void
    {
        Storage::fake('uploads');
        Storage::fake('local');
        $editor = User::factory()->create(['role' => Role::Editor]);
        // Red on the left, so which way it turned can be told.
        $image = imagecreatetruecolor(80, 40);
        imagefilledrectangle($image, 0, 0, 39, 39, imagecolorallocate($image, 255, 0, 0));
        ob_start();
        imagepng($image);
        $media = app(MediaLibrary::class)->add(UploadedFile::fake()->createWithContent('wide.png', ob_get_clean()));

        $this->actingAs($editor)->postJson("/admin/media/{$media->id}/adjust", ['turn' => 1, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 0.5])
            ->assertOk()->assertJsonPath('file.width', 40)->assertJsonPath('file.height', 40)->assertJsonPath('file.changed', true);
        // Turned clockwise, the left half is on top, and the top half was kept.
        $kept = imagecreatefromstring(Storage::disk('uploads')->get($media->path));
        $this->assertSame(255, imagecolorsforindex($kept, imagecolorat($kept, 20, 20))['red']);

        $this->actingAs($editor)->postJson("/admin/media/{$media->id}/original")
            ->assertOk()->assertJsonPath('file.width', 80)->assertJsonPath('file.changed', false);
        Storage::disk('local')->assertMissing($media->originalPath());
    }

    public function test_the_chosen_part_is_styled_on_the_public_site(): void
    {
        Storage::fake('uploads');
        $editor = User::factory()->create(['role' => Role::Editor]);
        $media = app(MediaLibrary::class)->add(UploadedFile::fake()->image('face.jpg', 60, 60));

        $this->actingAs($editor)->put("/admin/media/{$media->id}", ['focal_x' => 20, 'focal_y' => 70])->assertSessionHasNoErrors();
        $this->assertSame('20% 70%', Media::focalPoints()["/{$media->path}"]);
        $this->assertStringContainsString("img[src$=\"/{$media->path}\"] { object-position: 20% 70%; }", view('site-styles')->render());

        $this->actingAs($editor)->put("/admin/media/{$media->id}", ['focal_x' => null, 'focal_y' => null]);
        $this->assertSame([], Media::focalPoints());
    }

    public function test_a_writer_who_cannot_edit_content_may_not_change_pictures(): void
    {
        Storage::fake('uploads');
        $media = app(MediaLibrary::class)->add(UploadedFile::fake()->image('a.jpg', 20, 20));
        $member = User::factory()->create(['role' => Role::Member]);

        $this->actingAs($member)->postJson("/admin/media/{$media->id}/adjust", ['turn' => 1, 'x' => 0, 'y' => 0, 'w' => 1, 'h' => 1])->assertForbidden();
    }
}
