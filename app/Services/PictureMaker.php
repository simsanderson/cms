<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Setting;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Pictures made by AI through OpenRouter. Each one waits out of the public's reach until the
 * owner keeps it in the library; the ones nobody keeps are thrown away after a day.
 */
class PictureMaker
{
    public const DEFAULT_MODEL = 'bytedance-seed/seedream-4.5';

    public const SHAPES = ['square' => '1:1', 'wide' => '16:9', 'tall' => '9:16'];

    private const KINDS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp'];

    public static function ready(): bool
    {
        return filled(Setting::group('translator')['key'] ?? null);
    }

    public static function model(): string
    {
        return Setting::group('pictures')['model'] ?? self::DEFAULT_MODEL;
    }

    /** @return array<int, array{id: string, name: string}> every model OpenRouter says can draw */
    public static function models(): array
    {
        $models = Cache::get('picture-models');

        if ($models === null) {
            try {
                $models = collect(Http::timeout(10)->get('https://openrouter.ai/api/v1/images/models')->throw()->json('data'))
                    ->map(fn (array $one) => [
                        'id' => $one['id'], 'name' => $one['name'] ?? $one['id'],
                        'shapes' => isset($one['supported_parameters']['aspect_ratio']),
                    ])->sortBy('name')->values()->all();
                Cache::put('picture-models', $models, now()->addDay());
            } catch (Throwable $e) {
                report($e);
                $models = [];
            }
        }

        return $models ?: [['id' => self::DEFAULT_MODEL, 'name' => self::DEFAULT_MODEL, 'shapes' => true]];
    }

    /** @return array{id: string, cost: float|null} one new picture, not yet in the library */
    public function make(string $words, string $shape, bool $icon, string $model): array
    {
        if (! self::ready()) {
            throw new RuntimeException(__('The AI is not switched on yet. Add your OpenRouter key under Settings, AI.'));
        }

        $this->tidy();
        $known = collect(self::models())->firstWhere('id', $model);

        if ($icon) {
            // Said to the model, not to a person, so it is not translated.
            $words .= "\n\nDraw it as an app icon: one simple, clear symbol in the middle, flat colors, a plain solid background that fills the whole square, no rounded corners, no words.";
        }

        set_time_limit(180);
        try {
            $response = Http::withToken(Setting::group('translator')['key'])->timeout(150)->post('https://openrouter.ai/api/v1/images', [
                'model' => $model, 'prompt' => $words,
                ...(($known['shapes'] ?? true) ? ['aspect_ratio' => self::SHAPES[$shape]] : []),
            ]);
        } catch (ConnectionException) {
            throw new RuntimeException(__('The AI service could not be reached. Try again.'));
        }

        if (! $response->successful()) {
            throw new RuntimeException(__('The AI service refused the request.').' '.$response->json('error.message'));
        }

        $bytes = base64_decode((string) $response->json('data.0.b64_json'), true);
        // What is inside decides what it is, whatever the service called it.
        $kind = $bytes ? (new \finfo(FILEINFO_MIME_TYPE))->buffer($bytes) : null;

        if (! isset(self::KINDS[$kind]) || strlen($bytes) > MediaLibrary::MAX_KILOBYTES * 1024) {
            throw new RuntimeException(__('The AI service sent back no picture that can be used. Try another model.'));
        }

        $id = (string) Str::uuid();

        if (! Storage::disk('local')->put("pictures/$id.".self::KINDS[$kind], $bytes)) {
            throw new RuntimeException(__('The picture could not be saved. Check that the storage folder can be written to.'));
        }

        Setting::saveGroup('pictures', ['model' => $model]);
        $cost = $response->json('usage.cost');

        return ['id' => $id, 'cost' => is_numeric($cost) ? (float) $cost : null];
    }

    /** Where a picture not yet kept is, or null when it is gone. */
    public function waiting(string $id): ?string
    {
        foreach (self::KINDS as $ending) {
            if (Storage::disk('local')->exists("pictures/$id.$ending")) {
                return "pictures/$id.$ending";
            }
        }

        return null;
    }

    public function keep(string $id, string $words, MediaLibrary $library): Media
    {
        $path = $this->waiting($id) ?? throw new RuntimeException(__('That picture is no longer here. Make it again.'));
        $file = Storage::disk('local')->path($path);
        $title = Str::limit(Str::squish($words), 80, '');

        $media = $library->add(new UploadedFile($file, (Str::slug($title) ?: 'picture').'.'.pathinfo($path, PATHINFO_EXTENSION), mime_content_type($file), null, true));
        $media->update(['title' => $title, 'alt' => Str::limit(Str::squish($words), 200, '')]);
        Storage::disk('local')->delete($path);

        return $media;
    }

    private function tidy(): void
    {
        $disk = Storage::disk('local');

        foreach ($disk->files('pictures') as $path) {
            if ($disk->lastModified($path) < now()->subDay()->getTimestamp()) {
                $disk->delete($path);
            }
        }
    }
}
