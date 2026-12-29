<?php

use App\Enums\Role;
use App\Models\Media;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    Storage::fake('uploads');
    Cache::forget('picture-models');
});

function drawn(int $side = 1024): array
{
    $image = imagecreatetruecolor($side, $side);
    ob_start();
    imagepng($image);

    return ['data' => [['b64_json' => base64_encode(ob_get_clean())]], 'usage' => ['cost' => 0.04]];
}

test('the owner describes a picture, sees it, keeps it, and it can be the app icon', function () {
    Setting::saveGroup('translator', ['key' => 'k']);
    Http::fake([
        'openrouter.ai/api/v1/images/models' => Http::response(['data' => [['id' => 'some/model', 'name' => 'Some', 'supported_parameters' => ['aspect_ratio' => []]]]]),
        'openrouter.ai/api/v1/images' => Http::response(drawn()),
    ]);
    $this->actingAs(person(Role::Owner));

    $this->getJson('/admin/pictures/options')->assertOk()->assertJsonPath('ready', true)->assertJsonPath('models.0.id', 'some/model');
    $made = $this->postJson('/admin/pictures', ['words' => 'A lighthouse', 'shape' => 'square', 'icon' => true, 'model' => 'some/model'])
        ->assertOk()->assertJsonPath('cost', 0.04)->json();
    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/images') && $request['aspect_ratio'] === '1:1' && str_contains($request['prompt'], 'app icon'));

    // Seen, but not in the library until it is kept.
    $this->get("/admin/pictures/{$made['id']}")->assertOk();
    expect(Media::count())->toBe(0);

    $kept = $this->postJson("/admin/pictures/{$made['id']}/keep", ['words' => 'A lighthouse'])->assertOk()->json('media');
    expect(Media::sole()->only('title', 'alt', 'type', 'width'))->toBe(['title' => 'A lighthouse', 'alt' => 'A lighthouse', 'type' => 'image/png', 'width' => 1024]);
    $this->get("/admin/pictures/{$made['id']}")->assertNotFound();

    $this->post('/admin/settings/icon', ['media' => $kept['id'], 'color' => '#ffffff'])->assertSessionHasNoErrors();
    expect(Setting::group('icon')['media'])->toBe($kept['id']);
});

test('without a key, or with something that is no picture, nothing is kept', function () {
    $this->actingAs(person(Role::Owner));
    Http::fake(['openrouter.ai/api/v1/images' => Http::response(['data' => [['b64_json' => base64_encode('<svg onload=alert(1)>')]]]), '*' => Http::response(['data' => []])]);
    $ask = ['words' => 'A lighthouse', 'shape' => 'wide', 'model' => 'some/model'];

    $this->postJson('/admin/pictures', $ask)->assertStatus(422);
    Setting::saveGroup('translator', ['key' => 'k']);
    $this->postJson('/admin/pictures', $ask)->assertStatus(422);
    expect(Storage::disk('local')->files('pictures'))->toBe([]);
});

test('only the owner can spend money on pictures', function () {
    $this->actingAs(person(Role::Admin));

    $this->getJson('/admin/pictures/options')->assertForbidden();
    $this->postJson('/admin/pictures', ['words' => 'x', 'shape' => 'square', 'model' => 'some/model'])->assertForbidden();
});
