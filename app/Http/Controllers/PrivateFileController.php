<?php

namespace App\Http\Controllers;

use App\Models\Media;
use App\Support\Audience;
use Illuminate\Support\Facades\Storage;

/** Hands a file kept for members to those it is for. */
class PrivateFileController extends Controller
{
    public function __invoke(Media $media, string $kind)
    {
        if (! (new Audience(auth()->user()))->allows($media->audience)) {
            if (auth()->guest()) {
                return redirect()->guest(route('login'));
            }

            abort_if(Audience::opening($media->audience)->isEmpty(), 403, __('This is for other members.'));

            return redirect('/membership');
        }

        $disk = Storage::disk($media->disk);
        $thumb = $kind === 'thumb' && $disk->exists($media->thumbPath());
        $path = $thumb ? $media->thumbPath() : $media->path;
        abort_unless($disk->exists($path), 404);

        $response = response()->file($disk->path($path), [
            'Content-Type' => $thumb ? 'image/webp' : $media->type,
            'Content-Disposition' => 'inline; filename="'.$media->name.'.'.($thumb ? 'webp' : $media->ext).'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);

        // A file response calls itself public; no cache between may keep this one.
        $response->setPrivate();

        return $response;
    }
}
