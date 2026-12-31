<?php

namespace App\Services;

use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Setting;

/**
 * Where an address of the site this one replaced leads now. Asked only when nothing here answers
 * to it: first what was written under Settings, then what an old WordPress address usually meant.
 */
class OldAddress
{
    public static function for(string $path): ?string
    {
        $path = trim(rawurldecode($path), '/');

        if ($path === '') {
            return null;
        }

        if ($to = Setting::group('redirects')['list'][mb_strtolower($path)] ?? null) {
            return str_starts_with($to, 'https://') ? $to : url($to);
        }

        $parts = explode('/', $path);

        if (str_starts_with($path, 'wp-content/uploads/')) {
            $media = Media::where('disk', '!=', 'local')->where('source_url', 'like', '%/'.addcslashes($path, '%_\\'))->first();

            return $media ? url($media->url) : null;
        }

        $fixed = ['product-category' => '/shop', 'my-account' => '/account', 'event' => '/events', 'category' => '/blog', 'tag' => '/blog', 'author' => '/blog'];

        if (isset($fixed[$parts[0]]) && ! ($parts[0] === 'event' && count($parts) > 1)) {
            return url($fixed[$parts[0]]);
        }

        // What it was called is the last part, whatever it sat under there.
        $slug = end($parts);

        if (! preg_match('/^[a-z0-9\-]+$/i', $slug)) {
            return null;
        }

        $found = match (true) {
            $parts[0] === 'product' && Product::where('slug', $slug)->where('published', true)->exists() => '/shop/'.$slug,
            $parts[0] === 'event' => '/events/'.$slug,
            (bool) ($page = Page::where('slug', $slug)->where('published', true)->first()) => $page->is_home ? '/' : '/'.$page->slug,
            Post::out()->where('slug', $slug)->exists() => '/blog/'.$slug,
            default => null,
        };

        // Never back to where they already are.
        return $found !== null && trim($found, '/') !== $path ? url($found) : null;
    }
}
