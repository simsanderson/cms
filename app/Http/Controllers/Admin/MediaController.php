<?php

namespace App\Http\Controllers\Admin;

use App\Support\Search;
use App\Http\Controllers\Controller;
use App\Models\Media;
use App\Services\MediaLibrary;
use App\Support\Notice;
use Illuminate\Http\Request;
use Inertia\Inertia;

class MediaController extends Controller
{
    public function index(Request $request)
    {
        return Inertia::render('media', $this->page($request));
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

        $added = array_map(fn ($file) => $this->shape($library->add($file)), array_values($request->file('files')));

        if ($request->expectsJson()) {
            return response()->json(['added' => $added]);
        }

        Notice::success(__('Uploaded'));

        return back();
    }

    public function update(Request $request, Media $media)
    {
        $media->update($request->validate(['title' => ['nullable', 'string', 'max:200'], 'alt' => ['nullable', 'string', 'max:200']]));
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(Media $media, MediaLibrary $library)
    {
        $library->remove($media);
        Notice::success(__('Deleted'));

        return back();
    }

    /** @return array<string, mixed> */
    private function page(Request $request): array
    {
        $search = trim((string) $request->query('search'));
        $page = Media::query()
            ->when($request->boolean('images'), fn ($query) => $query->where('type', 'like', 'image/%'))
            ->when($search !== '', fn ($query) => $query->where(fn ($q) => Search::orContains(Search::orContains($q, 'title', $search), 'alt', $search)))
            ->latest('id')->paginate(24)->withQueryString();

        return [
            'files' => collect($page->items())->map($this->shape(...)),
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
            'search' => trim((string) $request->query('search')),
        ];
    }

    /** @return array<string, mixed> */
    private function shape(Media $media): array
    {
        return $media->only(['id', 'title', 'alt', 'type', 'ext', 'url', 'thumb_url', 'width', 'height', 'size']);
    }
}
