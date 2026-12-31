<?php

namespace App\Http\Controllers;

use App\Models\Lesson;
use App\Models\Media;
use App\Models\Product;
use App\Support\Audience;
use Illuminate\Support\Facades\Storage;

/** Hands a file kept for members to those it is for. */
class PrivateFileController extends Controller
{
    public function __invoke(Media $media, string $kind)
    {
        if (! (new Audience(auth()->user()))->allows($media->audience)) {
            if (auth()->guest()) {
                return redirect()->guest(url('/login'));
            }

            abort_if(Audience::opening($media->audience)->isEmpty(), 403, __('This is for other members.'));

            return redirect('/membership');
        }

        // What is for sale or taught is handed out through the shop and the course, not by number.
        $user = auth()->user();
        abort_if($media->audience === 'staff' && ! $user->role->editsContent() && $media->user_id !== $user->id
            && (Lesson::using($media->id) !== null || Product::where('file_id', $media->id)->exists()), 403);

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
