<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/** The small picture a person shows of themself. */
class AccountPictureController extends Controller
{
    public function store(Request $request)
    {
        $request->validate(['picture' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120', 'dimensions:max_width=8000,max_height=8000']]);

        try {
            // Drawn afresh, so nothing hidden in the file, such as where it was taken, is kept.
            $picture = (new ImageManager(new Driver))->read($request->file('picture')->getRealPath())->cover(256, 256)->toWebp(82);
        } catch (Throwable) {
            return back()->withErrors(['picture' => __('That picture could not be read.')]);
        }

        $path = 'avatars/'.Str::uuid().'.webp';
        Storage::disk('uploads')->put($path, (string) $picture);
        $this->keep($request, $path);

        return redirect('/account#picture')->with('picture', __('Your picture has been saved.'));
    }

    public function destroy(Request $request)
    {
        $this->keep($request, null);

        return redirect('/account#picture')->with('picture', __('Your picture has been removed.'));
    }

    private function keep(Request $request, ?string $path): void
    {
        $user = $request->user();
        $old = $user->avatar;
        $user->forceFill(['avatar' => $path])->save();

        if ($old) {
            Storage::disk('uploads')->delete($old);
        }
    }
}
