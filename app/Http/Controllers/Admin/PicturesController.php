<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\MediaLibrary;
use App\Services\PictureMaker;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Asking AI for pictures. It spends the owner's money, so only the owner reaches it. */
class PicturesController extends Controller
{
    public function options()
    {
        return response()->json(['ready' => PictureMaker::ready(), 'model' => PictureMaker::model(), 'models' => PictureMaker::models()]);
    }

    public function make(Request $request, PictureMaker $maker)
    {
        $data = $request->validate([
            'words' => ['required', 'string', 'max:2000'],
            'shape' => ['required', Rule::in(array_keys(PictureMaker::SHAPES))],
            'icon' => ['boolean'],
            'model' => ['required', 'string', 'max:100', 'regex:~^[\w.:/-]+$~'],
        ]);

        try {
            $made = $maker->make($data['words'], $data['shape'], (bool) ($data['icon'] ?? false), $data['model']);
        } catch (RuntimeException $e) {
            // Includes a service that could not be reached at all.
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json($made + ['url' => url('/admin/pictures/'.$made['id'])]);
    }

    public function show(string $id, PictureMaker $maker)
    {
        $path = $maker->waiting($id) ?? abort(404);

        return Storage::disk('local')->response($path, null, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, max-age=3600']);
    }

    public function keep(Request $request, string $id, PictureMaker $maker, MediaLibrary $library)
    {
        $data = $request->validate(['words' => ['required', 'string', 'max:2000']]);

        try {
            $media = $maker->keep($id, $data['words'], $library);
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['media' => $media->only(['id', 'title', 'alt', 'type', 'ext', 'url', 'thumb_url', 'width', 'height', 'size', 'audience'])]);
    }
}
