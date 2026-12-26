<?php

use App\Enums\Role;
use App\Filament\Resources\MediaResource;
use App\Models\Post;
use Awcodes\Curator\Models\Media;
use Awcodes\Curator\Resources\Media\Pages\CreateMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

test('an editor uploads a picture and it shows on a post', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));

    Livewire::test(CreateMedia::class)
        ->fillForm(['file' => [UploadedFile::fake()->image('photo.jpg', 40, 30)]])
        ->call('create')->assertHasNoFormErrors();

    $media = Media::sole();
    Storage::disk('uploads')->assertExists($media->path);

    Post::create(['title' => 'With picture', 'slug' => 'picture', 'published' => true, 'image_id' => $media->id]);
    $this->get('/blog/picture')->assertOk()->assertSee($media->url, false);
});

test('a script is not taken into the library', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Editor));

    Livewire::test(CreateMedia::class)
        ->fillForm(['file' => [UploadedFile::fake()->createWithContent('shell.php', '<?php echo 1;')]])
        ->call('create');

    expect(Media::count())->toBe(0)
        ->and(Storage::disk('uploads')->allFiles())->toBeEmpty();
});

test('only people who edit content reach the library', function () {
    $this->actingAs(person(Role::Member));
    expect(MediaResource::canViewAny())->toBeFalse();

    $this->actingAs(person(Role::Editor));
    expect(MediaResource::canViewAny())->toBeTrue();
});
