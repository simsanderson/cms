<?php

namespace App\Http\Controllers\Admin;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\OrderItem;
use App\Models\Product;
use App\Services\FileAccess;
use App\Services\MediaLibrary;
use App\Support\Audience;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use RuntimeException;

class MediaController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('media', [...$this->page($request), 'canMake' => $request->user()->can('owner')]);
    }

    /** The same list for the "choose a picture" modal. */
    public function browse(Request $request)
    {
        return response()->json($this->page($request));
    }

    public function store(Request $request, MediaLibrary $library)
    {
        $request->validate([
            'files' => ['required', 'array', 'max:20'],
            'files.*' => ['file', 'max:'.MediaLibrary::MAX_KILOBYTES, 'mimetypes:'.implode(',', array_keys(MediaLibrary::TYPES))],
        ], ['files.*.mimetypes' => __('That kind of file cannot be uploaded.'), 'files.*.max' => __('That file is too large.'),
            'files.*.uploaded' => __('That file is bigger than this server accepts (:size).', ['size' => ini_get('upload_max_filesize')])]);

        $added = array_map(fn ($file) => $this->shape($library->add($file, fit: true)), array_values($request->file('files')));

        if ($request->expectsJson()) {
            return response()->json(['added' => $added]);
        }

        Notice::success(__('Uploaded'));

        return back();
    }

    /** One piece of a file. A host takes only so much at once, so large files come a little at a time. */
    public function piece(Request $request, MediaLibrary $library)
    {
        $data = $request->validate([
            'id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:255'],
            'offset' => ['required', 'integer', 'min:0'], 'total' => ['required', 'integer', 'min:1', 'max:'.(MediaLibrary::MAX_LARGE_KILOBYTES * 1024)],
            'piece' => ['required', 'file', 'max:2048'], 'replace' => ['nullable', 'integer'],
        ], ['total.max' => __('That file is too large.')]);

        $folder = storage_path('app/private/pieces');
        File::ensureDirectoryExists($folder);
        $path = $folder.'/'.$request->user()->id.'-'.$data['id'];
        $offset = (int) $data['offset'];
        $total = (int) $data['total'];
        $piece = $request->file('piece');

        if ($offset === 0) {
            // What was abandoned half way is cleared out.
            foreach (File::files($folder) as $old) {
                if ($old->getMTime() < time() - 86400) {
                    File::delete($old->getPathname());
                }
            }
            File::delete($path);
        }

        clearstatcache();
        abort_unless((is_file($path) ? filesize($path) : 0) === $offset && $offset + $piece->getSize() <= $total, 409, __('The upload was interrupted. Try again.'));
        File::append($path, $piece->getContent());
        clearstatcache();

        if (filesize($path) < $total) {
            return response()->json([]);
        }

        try {
            $file = new UploadedFile($path, $data['name'], null, null, true);
            $type = (string) $file->getMimeType();

            if (! isset(MediaLibrary::TYPES[$type])) {
                throw ValidationException::withMessages(['piece' => __('That kind of file cannot be uploaded.')]);
            }
            // A picture is opened to make its small copy, which a very large one cannot be.
            if (str_starts_with($type, 'image/') && $total > MediaLibrary::MAX_KILOBYTES * 1024) {
                throw ValidationException::withMessages(['piece' => __('That file is too large.')]);
            }

            if (! empty($data['replace'])) {
                abort_unless($request->user()->role->editsContent(), 403);
                $old = Media::findOrFail($data['replace']);

                // The address ends as it did, so what is sent must be the same kind.
                if ($old->type !== $type) {
                    throw ValidationException::withMessages(['piece' => __('Choose a file of the same kind (:kind), so its address can stay.', ['kind' => $old->ext])]);
                }

                return response()->json(['added' => $this->shape($library->replace($old, $file))]);
            }

            return response()->json(['added' => $this->shape($library->add($file, fit: true))]);
        } finally {
            File::delete($path);
        }
    }

    public function update(Request $request, Media $media, FileAccess $access)
    {
        $data = $request->validate(['title' => ['nullable', 'string', 'max:200'], 'alt' => ['nullable', 'string', 'max:200'],
            'audience' => ['sometimes', Rule::in([...array_keys(Audience::options()), $media->audience ?? 'all'])],
            'focal_x' => ['sometimes', 'nullable', 'integer', 'between:0,100'], 'focal_y' => ['sometimes', 'nullable', 'integer', 'between:0,100', 'required_with:focal_x']]);
        $media->update(Arr::except($data, 'audience'));

        if (isset($data['audience'])) {
            try {
                $access->set($media, $data['audience']);
            } catch (RuntimeException $e) {
                report($e);
                Notice::stay(__('The file could not be moved'), __('It may still be open to anyone. Check the server’s permissions on the uploads folder.'));

                return back();
            }
        }
        Notice::success(__('Saved'));

        return back();
    }

    /** Crops or turns a picture where it is. */
    public function adjust(Request $request, Media $media, MediaLibrary $library)
    {
        abort_unless($request->user()->role->editsContent() && $media->adjustable(), 403);
        $data = $request->validate([
            'turn' => ['required', 'integer', 'between:0,3'],
            'x' => ['required', 'numeric', 'between:0,0.99'], 'y' => ['required', 'numeric', 'between:0,0.99'],
            'w' => ['required', 'numeric', 'between:0.01,1'], 'h' => ['required', 'numeric', 'between:0.01,1'],
        ]);
        $library->adjust($media, (int) $data['turn'], array_map('floatval', Arr::only($data, ['x', 'y', 'w', 'h'])));

        return response()->json(['file' => $this->shape($media)]);
    }

    public function original(Request $request, Media $media, MediaLibrary $library)
    {
        abort_unless($request->user()->role->editsContent(), 403);

        return response()->json(['file' => $this->shape($library->original($media))]);
    }

    public function used(Request $request, Media $media, \App\Services\MediaUsage $usage)
    {
        abort_unless($request->user()->role->editsContent(), 403);

        return response()->json(['used' => $usage->of($media)]);
    }

    public function destroy(Media $media)
    {
        // A file that is for sale, or that someone has bought, stays: without it there is nothing to download.
        $sold = Product::where('file_id', $media->id)->orWhereHas('variants', fn ($query) => $query->where('file_id', $media->id))->value('title')
            ?? OrderItem::where('file_id', $media->id)->whereHas('order', fn ($query) => $query->whereIn('status', ['held', 'paid', 'sent']))->value('title');

        if ($sold !== null) {
            Notice::error(__('Not deleted'), __('This file is what buyers of “:name” download. Give the product another file first; a file someone has already bought cannot be deleted.', ['name' => $sold]));

            return back();
        }

        if ($lesson = Lesson::using($media->id)) {
            Notice::error(__('Not deleted'), __('The lesson “:name” uses this file. Take it out of the lesson first.', ['name' => $lesson]));

            return back();
        }

        if ($video = \App\Models\Video::where('video_id', $media->id)->value('title')) {
            Notice::error(__('Not deleted'), __('The library video “:name” uses this file. Take it out of the video first.', ['name' => $video]));

            return back();
        }

        if ($sermon = \App\Models\Sermon::using($media->id)) {
            Notice::error(__('Not deleted'), __('“:name” in :section uses this file. Take it out there first.', ['name' => $sermon, 'section' => \App\Support\SermonSection::name()]));

            return back();
        }

        if ($written = \App\Models\BlogEntry::where('pdf_id', $media->id)->value('title')) {
            Notice::error(__('Not deleted'), __('“:name” in :section uses this file. Take it out there first.', ['name' => $written, 'section' => __('Blogs')]));

            return back();
        }

        // The file stays where it is until it is deleted for good from the trash.
        $media->delete();
        Notice::success(__('Moved to the trash'));

        return back();
    }

    /** @return array<string, mixed> */
    private function page(Request $request): array
    {
        $search = trim((string) $request->query('search'));
        $page = Media::query()
            // Without the whole library: their own files, and what anyone can see already.
            ->when(! $request->user()->role->editsContent(), fn ($query) => $query->where(fn ($q) => $q->where('user_id', $request->user()->id)->orWhereNull('audience')->orWhere('audience', 'all')))
            ->when($request->boolean('images'), fn ($query) => $query->where('type', 'like', 'image/%'))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => Search::orContains(Search::orContains($q, 'title', $search), 'alt', $search)))
            ->latest('id')->paginate(24)->withQueryString();

        return [
            'files' => collect($page->items())->map($this->shape(...)),
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'search' => trim((string) $request->query('search')),
        ];
    }

    /** @return array<string, mixed> */
    private function shape(Media $media): array
    {
        return $media->only(['id', 'title', 'alt', 'type', 'ext', 'url', 'thumb_url', 'width', 'height', 'size', 'audience', 'focal_x', 'focal_y'])
            + ['adjustable' => $media->adjustable(), 'changed' => $media->adjustable() && Storage::disk('local')->exists($media->originalPath())];
    }
}
