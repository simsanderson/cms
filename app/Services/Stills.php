<?php

namespace App\Services;

use App\Models\Video;
use App\Support\VideoLink;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * A library video with no picture of its own shows YouTube's. The site keeps a copy and hands that
 * out: YouTube's own address for the picture names the video, and with that anyone could watch it.
 */
class Stills
{
    public static function has(Video $video): bool
    {
        return self::id($video) !== null;
    }

    /** Where the copy is on the private disk, fetched the first time it is asked for. */
    public function path(Video $video): ?string
    {
        if (! $id = self::id($video)) {
            return null;
        }

        $path = 'stills/'.md5($id).'.jpg';

        if (Storage::disk('local')->exists($path)) {
            return $path;
        }

        // One that could not be had is not asked for again on every visit.
        if (Cache::has("no-still:$id")) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get("https://i.ytimg.com/vi/$id/mqdefault.jpg");

            if ($response->successful() && str_starts_with((string) $response->header('Content-Type'), 'image/jpeg')) {
                Storage::disk('local')->put($path, $response->body());

                return $path;
            }
        } catch (Throwable $e) {
            report($e);
        }

        Cache::put("no-still:$id", true, now()->addHour());

        return null;
    }

    private static function id(Video $video): ?string
    {
        return preg_match('~youtube\.com/embed/([A-Za-z0-9_-]{11})(?![A-Za-z0-9_-])~', (string) VideoLink::embed($video->video_url), $found) ? $found[1] : null;
    }
}
