<?php

use App\Enums\Role;
use App\Models\Media;
use App\Services\MediaLibrary;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

function piece(string $id, string $bytes, int $offset, int $total, string $name = 'book.pdf'): array
{
    return ['id' => $id, 'name' => $name, 'offset' => $offset, 'total' => $total, 'piece' => UploadedFile::fake()->createWithContent('piece', $bytes)];
}

test('a file larger than one upload arrives in pieces', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Owner, twoStep: true));
    $bytes = "%PDF-1.4\n".str_repeat('a', 3000);
    $total = strlen($bytes);
    $id = '11111111-2222-3333-4444-555555555555';

    $this->postJson('/admin/media/piece', piece($id, substr($bytes, 0, 1000), 0, $total))->assertOk()->assertJsonMissingPath('added');
    // One out of turn is refused.
    $this->postJson('/admin/media/piece', piece($id, substr($bytes, 2000), 2000, $total))->assertStatus(409);
    $this->postJson('/admin/media/piece', piece($id, substr($bytes, 1000), 1000, $total))->assertOk()->assertJsonPath('added.title', 'book');

    $media = Media::sole();
    expect($media->size)->toBe($total)->and(Storage::disk('uploads')->get($media->path))->toBe($bytes);
});

test('pieces cannot bring in a kind of file that is refused, or one too large', function () {
    Storage::fake('uploads');
    $this->actingAs(person(Role::Owner, twoStep: true));
    $id = '11111111-2222-3333-4444-555555555556';
    $bad = '<?php echo 1;';

    $this->postJson('/admin/media/piece', piece($id, $bad, 0, strlen($bad), 'run.pdf'))->assertStatus(422);
    $this->postJson('/admin/media/piece', piece($id, 'x', 0, MediaLibrary::MAX_LARGE_KILOBYTES * 1024 + 1))->assertStatus(422);
    expect(Media::count())->toBe(0);
});
