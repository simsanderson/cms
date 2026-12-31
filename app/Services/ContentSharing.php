<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Models\ConnectedSite;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends a page or post to a connected site, and takes one in. A new copy arrives as a draft;
 * sending again replaces the copy's words and pictures, keeping its address and whether it shows.
 * The pictures and files it uses are copied too.
 */
class ContentSharing
{
    public const KINDS = ['page' => Page::class, 'post' => Post::class];

    public function __construct(private SiteConnector $connector, private MediaLibrary $library) {}

    /** @return int what that site answered; 0 if it did not */
    public function send(ConnectedSite $site, Model $record): int
    {
        try {
            return $this->connector->to($site)->timeout(120)->post('/api/content', [
                'kind' => $record instanceof Page ? 'page' : 'post',
                'id' => $record->id,
                'title' => $record->title,
                'slug' => $record->slug,
                'body' => $this->fromHere($record->body),
                'blocks' => Blocks::rewrite($record->blocks, fn (string $value) => $this->namedHere($value)),
                // Levels are each site's own, so there it is kept to anyone signed in.
                'members' => $record->audience !== 'all',
                'excerpt' => $record->excerpt,
                // Each says whether it was behind here, so it is not taken for current there.
                'translations' => collect($record->translations ?? [])->map(fn (array $one) => array_merge(Arr::except($one, 'mark'), isset($one['body']) ? ['body' => $this->fromHere($one['body'])] : [], isset($one['blocks']) ? ['blocks' => array_map($this->namedHere(...), $one['blocks'])] : [])
                    + ['behind' => ($one['mark'] ?? null) !== $record->wordsMark()])->all(),
                // A picture kept for members cannot be fetched, so their copy keeps what it has.
                'keep_image' => $record->image?->disk === 'local',
                'image' => $record->image?->disk === 'local' ? null : $record->image?->url,
                'image_alt' => $record->image?->alt,
            ])->status();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /** A file kept for members stays here, so its link there has to name this site. */
    public function fromHere(?string $body): ?string
    {
        return $body === null ? null : str_replace(['src="/private/', 'href="/private/'], ['src="'.url('/private').'/', 'href="'.url('/private').'/'], $body);
    }

    /** As fromHere, also for a value that is nothing but the address. */
    private function namedHere(string $value): string
    {
        return str_starts_with($value, '/private/') ? url($value) : (string) $this->fromHere($value);
    }

    /** @param array<string, mixed> $data */
    public function receive(ConnectedSite $from, array $data): Model
    {
        $model = self::KINDS[$data['kind']];
        $record = $model::where('source_site_id', $from->id)->where('source_id', $data['id'])->first();

        if (! $record) {
            $record = new $model;
            $record->forceFill(['source_site_id' => $from->id, 'source_id' => $data['id'], 'published' => false, 'slug' => $this->freeSlug($model, $data['slug'])]);
        }

        $record->title = $data['title'];

        // Only ever tightened: what this site chose for its copy is not loosened.
        if (! empty($data['members']) && ($record->audience ?? 'all') === 'all') {
            $record->audience = 'members';
        }
        $record->body = $this->bringFiles($from, (string) ($data['body'] ?? ''));
        $record->blocks = isset($data['blocks']) ? Blocks::clean($this->bringBlockFiles($from, $data['blocks'])) : null;

        if ($record instanceof Post) {
            $record->excerpt = $data['excerpt'] ?? null;
        }

        $mark = $record->wordsMark();
        $theirs = array_intersect_key($data['translations'] ?? [], Languages::AVAILABLE);
        $new = collect($theirs)->map(fn (array $one) => array_filter([
            'title' => $one['title'] ?? null, 'excerpt' => $one['excerpt'] ?? null,
            'body' => isset($one['body']) ? $this->bringFiles($from, $one['body']) : null,
            'blocks' => is_array($one['blocks'] ?? null) ? array_map(fn ($text) => $this->bringFiles($from, (string) $text), array_filter($one['blocks'], 'is_string')) : null,
        ]) + ['mark' => empty($one['behind']) ? $mark : null])->all();
        // Languages the sender has not sent (an older site sends none) stay as they are here.
        $record->translations = ($new + ($record->translations ?? [])) ?: null;

        $image = $data['image'] ?? null;
        if (empty($data['keep_image'])) {
            $brought = $image ? $this->bring($from, $image, $data['image_alt'] ?? null)?->id : null;
            // A picture that could not be fetched leaves theirs alone.
            $record->image_id = $image ? ($brought ?? $record->image_id) : null;
        }
        $record->save();

        return $record;
    }

    private function freeSlug(string $model, string $slug): string
    {
        $free = $slug;

        for ($i = 2; $model::where('slug', $free)->exists() || ($model === Page::class && in_array($free, Page::reserved(), true)); $i++) {
            $free = "$slug-$i";
        }

        return $free;
    }

    /** The same for blocks, where a picture or link may be nothing but the address. */
    public function bringBlockFiles(ConnectedSite $from, array $blocks): array
    {
        $alone = '~^(?:'.preg_quote($from->url, '~').')?/uploads/[A-Za-z0-9._-]+$~';

        return Blocks::rewrite($blocks, function (string $value) use ($from, $alone) {
            if (! preg_match($alone, $value)) {
                return $this->bringFiles($from, $value);
            }

            return $this->bring($from, $value)?->url ?? (str_starts_with($value, '/') ? $from->url.$value : $value);
        });
    }

    /** Copies what the words link to in the sender's uploads, and points the words at the copies. */
    public function bringFiles(ConnectedSite $from, string $body): string
    {
        $pattern = '~\b(src|href)="((?:'.preg_quote($from->url, '~').')?/uploads/[A-Za-z0-9._-]+)"~';

        return preg_replace_callback($pattern, function (array $found) use ($from) {
            $media = $this->bring($from, $found[2]);
            $there = str_starts_with($found[2], '/') ? $from->url.$found[2] : $found[2];

            // A file that would not come still shows from where it is.
            return $found[1].'="'.($media ? $media->url : $there).'"';
        }, $body);
    }

    /** One file from the sender's uploads, and only from there. */
    public function bring(ConnectedSite $from, string $address, ?string $alt = null): ?Media
    {
        $address = str_starts_with($address, '/') ? $from->url.$address : $address;
        $name = str_starts_with($address, $from->url.'/uploads/') ? substr($address, strlen($from->url.'/uploads/')) : '';

        if (! preg_match('~^[A-Za-z0-9_-]+\.[A-Za-z0-9]+$~', $name)) {
            return null;
        }

        if ($had = Media::withTrashed()->where('source_url', $address)->first()) {
            // In use again, so it comes out of the trash.
            if ($had->trashed()) {
                $had->restore();
            }

            return $had;
        }

        $temp = tempnam(sys_get_temp_dir(), 'cms');

        try {
            $response = Http::timeout(30)->withoutRedirecting()->get($address);

            if (! $response->successful() || strlen($response->body()) > MediaLibrary::MAX_KILOBYTES * 1024) {
                return null;
            }

            file_put_contents($temp, $response->body());
            $file = new UploadedFile($temp, $name, null, null, true);

            if (! isset(MediaLibrary::TYPES[(string) $file->getMimeType()])) {
                return null;
            }

            $media = $this->library->add($file);
            $media->forceFill(['source_url' => $address, 'alt' => $alt])->save();

            return $media;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($temp);
        }
    }
}
