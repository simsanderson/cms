<?php

namespace App\Services;

use App\Models\ConnectedSite;
use App\Models\Media;
use App\Models\Product;
use App\Models\Translation;
use App\Services\Usps;
use App\Support\Money;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * Sends a product to a connected site, which keeps its own copy and goes on selling it if this
 * one is down. Sending again brings the words, pictures and choices up to date. What belongs to
 * that site stays its own: its stock, whether it is published, and any price it has changed.
 * Taking a product off sale here takes the copies off sale too.
 */
class ProductSharing
{
    /** Answered when the copy was made but a picture or the file for sale did not arrive. */
    public const PARTLY = 207;

    private bool $missing = false;

    public function __construct(private SiteConnector $connector, private ContentSharing $content, private MediaLibrary $library) {}

    /** @return int what that site answered; 0 if it did not */
    public function send(ConnectedSite $site, Product $product): int
    {
        $picture = fn (?Media $media) => $media && $media->disk !== 'local' ? ['url' => $media->url, 'alt' => $media->alt] : null;

        try {
            $answer = $this->connector->to($site)->timeout(180)->post('/api/products', [
                'id' => $product->id, 'title' => $product->title, 'slug' => $product->slug, 'category' => $product->category, 'also' => $product->also ?? [],
                'excerpt' => $product->excerpt, 'body' => $product->body,
                'translations' => $product->translations ?? [],
                'published' => (bool) $product->published,
                // The names of choices and the category are the site's own wording, translated on their own.
                'wording' => $this->wording([...$product->categories(), ...$product->variants->pluck('name')->all()]),
                'kind' => $product->kind, 'currency' => Money::currency(), 'price' => $product->price, 'was_price' => $product->was_price,
                'sku' => $product->sku, 'weight' => $product->weight, 'media_mail' => $product->media_mail, 'taxable' => $product->taxable,
                // Levels are each site's own, so there it is kept to anyone signed in.
                'members' => $product->audience !== 'all', 'show_to_all' => (bool) $product->show_to_all,
                // Whether it is counted here; how many there are is each site's own.
                'counted' => $product->stock !== null,
                'image' => $picture($product->image),
                'pictures' => $product->gallery()->map($picture)->filter()->values()->all(),
                'variants' => $product->variants->map(fn ($one) => ['id' => $one->id, 'name' => $one->name, 'price' => $one->price, 'sku' => $one->sku, 'weight' => $one->weight, 'counted' => $one->stock !== null, 'digital' => (bool) $one->digital, 'file' => $this->offer($one->file)])->all(),
                // A file for sale is fetched by an address that works for an hour.
                'file' => $this->offer($product->file),
            ]);

            if (! $answer->successful()) {
                return $answer->status();
            }

            DB::table('product_sends')->insertOrIgnore(['product_id' => $product->id, 'connected_site_id' => $site->id]);

            return $answer->json('missing') ? self::PARTLY : $answer->status();
        } catch (Throwable $e) {
            report($e);

            return 0;
        }
    }

    /**
     * Tells every site holding a copy to stop selling it.
     *
     * @return list<string> the names of those that could not be told
     */
    public function withdraw(Product $product): array
    {
        $failed = [];
        $ids = DB::table('product_sends')->where('product_id', $product->id)->pluck('connected_site_id');

        foreach (ConnectedSite::whereKey($ids)->get() as $site) {
            try {
                $this->connector->to($site)->timeout(20)->post('/api/products/withdraw', ['id' => $product->id])->throw();
            } catch (Throwable $e) {
                report($e);
                $failed[] = $site->name;
            }
        }

        return $failed;
    }

    /**
     * @param  array<?string>  $strings
     * @return array<string, array<string, string>> language => the wording => its translation
     */
    private function wording(array $strings): array
    {
        $strings = array_filter($strings, 'filled');
        $found = [];

        foreach (Translation::whereIn('key_hash', array_map(sha1(...), $strings))->where('locale', '!=', 'en')->get() as $one) {
            $found[$one->locale][$one->key] = $one->value;
        }

        return $found;
    }

    /** @param array<string, mixed> $data */
    public function receive(ConnectedSite $from, array $data): Product
    {
        $this->missing = false;
        $product = Product::with('variants')->where('source_site_id', $from->id)->where('source_id', $data['id'])->first();
        $new = ! $product;
        // A figure in another money says nothing here.
        $same = $data['currency'] === Money::currency();

        if ($new) {
            $slug = $free = $data['slug'];

            for ($i = 2; Product::where('slug', $free)->exists(); $i++) {
                $free = "$slug-$i";
            }

            $product = new Product;
            $product->forceFill([
                'source_site_id' => $from->id, 'source_id' => $data['id'], 'slug' => $free, 'published' => false,
                'price' => $same ? $data['price'] : 0, 'was_price' => $same ? $data['was_price'] ?? null : null,
                // None until this site says how many it has.
                'stock' => ! empty($data['counted']) ? 0 : null,
            ]);
        } elseif ($same && $product->price === $product->source_price) {
            // Still the price it came with, so it follows.
            $product->price = $data['price'];
            $product->was_price = $data['was_price'] ?? null;
        }

        $product->forceFill([
            'title' => $data['title'], 'category' => $data['category'] ?? null, 'also' => ($data['also'] ?? []) ?: null, 'excerpt' => $data['excerpt'] ?? null, 'body' => isset($data['body']) ? $this->content->bringFiles($from, $data['body']) : null,
            'kind' => $data['kind'], 'sku' => $data['sku'] ?? null, 'weight' => $data['weight'] ?? null,
            'media_mail' => (bool) ($data['media_mail'] ?? false), 'taxable' => (bool) ($data['taxable'] ?? true),
            'source_price' => $same ? $data['price'] : null, 'source_was_price' => $same ? $data['was_price'] ?? null : null,
        ]);

        $theirs = array_intersect_key($data['translations'] ?? [], Languages::AVAILABLE);
        $product->translations = collect($theirs)->map(fn (array $one) => array_filter(array_intersect_key($one, array_flip(Product::TRANSLATED)), 'is_string'))
            ->map(fn (array $one) => isset($one['body']) ? ['body' => $this->content->bringFiles($from, $one['body'])] + $one : $one)->filter()->all() ?: null;

        // Only ever tightened: what this site chose for its copy is not loosened.
        if (! empty($data['members']) && ($product->audience ?? 'all') === 'all') {
            $product->audience = 'members';
            $product->show_to_all = ! empty($data['show_to_all']);
        }

        // Off sale there is off sale here. Putting it back on sale is for this site to do.
        if (array_key_exists('published', $data) && ! $data['published']) {
            $product->published = false;
        }

        $bring = function (?array $picture) use ($from): ?int {
            $id = $picture ? $this->content->bring($from, $picture['url'], $picture['alt'] ?? null)?->id : null;
            $this->missing = $this->missing || ($picture && ! $id);

            return $id;
        };
        $product->image_id = $bring($data['image'] ?? null) ?? (empty($data['image']) ? null : $product->image_id);
        $product->pictures = array_values(array_filter(array_map($bring, $data['pictures'] ?? []))) ?: null;

        if ($data['kind'] === 'download' && ! empty($data['file'])) {
            $brought = $this->bringFile($from, $data['file']);
            $this->missing = $this->missing || ! $brought;
            $product->file_id = $brought ?? $product->file_id;
        } else {
            $product->file_id = null;
        }

        // A download with no file must not be sold.
        if ($product->kind === 'download' && ! $product->file_id) {
            $product->published = false;
        }

        DB::transaction(function () use ($product, $data, $same) {
            $product->save();
            $kept = [];

            foreach (array_values($data['variants'] ?? []) as $position => $one) {
                $variant = $product->variants()->where('source_id', $one['id'])->first();
                $price = $same ? $one['price'] ?? null : null;

                if (! $variant) {
                    $variant = $product->variants()->make();
                    $variant->forceFill(['source_id' => $one['id'], 'price' => $price, 'stock' => ! empty($one['counted']) ? 0 : null]);
                } elseif ($same && $variant->price === $variant->source_price) {
                    $variant->price = $price;
                }

                $variant->digital = ! empty($one['digital']);

                if (! empty($one['file'])) {
                    $brought = $this->bringFile($from, $one['file']);
                    $this->missing = $this->missing || ! $brought;
                    // Put out of stock for want of its file, it is for sale again once that arrives.
                    if ($brought && ! $variant->file_id && empty($one['counted'])) {
                        $variant->stock = null;
                    }

                    $variant->file_id = $brought ?? $variant->file_id;

                    // A choice that promises a file must not be sold without it.
                    if (! $variant->file_id) {
                        $variant->stock = 0;
                    }
                } else {
                    $variant->file_id = null;
                }

                $variant->forceFill(['name' => $one['name'], 'sku' => $one['sku'] ?? null, 'weight' => $one['weight'] ?? null, 'source_price' => $price, 'position' => $position])->save();
                $kept[] = $variant->id;
            }

            $product->variants()->whereNotIn('id', $kept)->delete();

            // Where only USPS sends, something with no weight could not be paid for.
            if ($product->published && Usps::needsWeight() && Usps::weightless($product->load('variants'))) {
                $product->forceFill(['published' => false])->save();
            }
        });

        // Only the category and the names of choices, and never a string the site's own screens use.
        $named = array_merge((array) ($data['category'] ?? []), $data['also'] ?? [], array_column($data['variants'] ?? [], 'name'));
        $ours = json_decode((string) file_get_contents(lang_path('es.json')), true) ?? [];

        foreach (array_intersect_key($data['wording'] ?? [], Languages::AVAILABLE) as $code => $words) {
            foreach (array_intersect_key($words, array_flip(array_filter($named, 'is_string'))) as $english => $value) {
                // Wording this site already has for the same string stays.
                if (is_string($value) && ! isset($ours[$english]) && ! Translation::where(['locale' => $code, 'key_hash' => sha1((string) $english)])->exists()) {
                    Translation::put($code, (string) $english, $value, (string) $english);
                }
            }
        }

        return $product;
    }

    public function missing(): bool
    {
        return $this->missing;
    }

    /** The copy of a product the main site has taken off sale. */
    public function withdrawn(ConnectedSite $from, int $id): void
    {
        Product::where('source_site_id', $from->id)->where('source_id', $id)->update(['published' => false]);
    }

    /** @return array<string, string>|null where a connected site fetches a file sold here */
    private function offer(?Media $file): ?array
    {
        return $file ? [
            'path' => URL::temporarySignedRoute('shared.file', now()->addHour(), ['media' => $file->id], absolute: false),
            'key' => $file->name, 'name' => $file->title.'.'.$file->ext,
        ] : null;
    }

    /** The file that is sold, kept where only staff can open it. */
    public function bringFile(ConnectedSite $from, array $file): ?int
    {
        if (! str_starts_with($file['path'], '/shared-file/')) {
            return null;
        }

        $source = $from->url.'/shared-file/'.$file['key'];

        if ($had = Media::withTrashed()->where('source_url', $source)->first()) {
            // In use again, so it comes out of the trash.
            if ($had->trashed()) {
                $had->restore();
            }

            return $had->id;
        }

        $temp = tempnam(sys_get_temp_dir(), 'cms');

        try {
            // Straight to disk: a lesson video is larger than what fits in memory.
            $limit = MediaLibrary::MAX_LARGE_KILOBYTES * 1024;
            $response = Http::timeout(600)->withoutRedirecting()->sink($temp)
                ->withOptions(['progress' => function ($total, $got) use ($limit) {
                    if ($got > $limit) {
                        throw new \RuntimeException('The file is too large.');
                    }
                }])->get($from->url.$file['path']);

            if (! $response->successful()) {
                return null;
            }

            // Where nothing is written to the sink, as with a faked answer.
            clearstatcache();

            if (filesize($temp) === 0) {
                file_put_contents($temp, $response->body());
            }
            $upload = new UploadedFile($temp, $file['name'], null, null, true);

            if (! isset(MediaLibrary::TYPES[(string) $upload->getMimeType()])) {
                return null;
            }

            $media = $this->library->add($upload);
            $media->forceFill(['source_url' => $source])->save();
            app(FileAccess::class)->set($media, 'staff');

            return $media->id;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($temp);
        }
    }
}
