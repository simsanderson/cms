<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\BlogEntry;
use App\Services\Blogs;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\Uploads;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

use function Illuminate\Support\defer;

/** Writing on a blog. Every way in checks that the blog is theirs to write on. */
class EntriesController extends Controller
{
    public function index(Request $request, int $blog)
    {
        $blog = BlogsController::mine($blog);
        $search = trim((string) $request->query('search'));
        $found = $blog->entries()->when($search !== '', fn ($query) => $query->where('title', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->latest('written_on')->latest('id')->paginate(25)->withQueryString();

        return Inertia::render('list', [
            'title' => $blog->name,
            'columns' => collect(['date' => __('Date'), 'title' => __('Title'), 'published' => __('Published')])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => false])->values(),
            'rows' => collect($found->items())->map(fn (BlogEntry $one) => [
                'id' => $one->id,
                'cells' => ['date' => $one->written_on->translatedFormat('j M Y'), 'title' => $one->title, 'published' => $one->published],
                'actions' => [
                    Act::go(__('Edit'), "/admin/blogs/{$blog->id}/entries/{$one->id}/edit"),
                    Act::go(__('View'), url("blogs/{$blog->slug}/{$one->slug}"), true),
                    Act::delete("/admin/blogs/{$blog->id}/entries/{$one->id}", __('Delete :name?', ['name' => $one->title])),
                ],
            ]),
            'headerActions' => [Act::go(__('Back'), '/admin/blogs'), Act::go(__('New entry'), "/admin/blogs/{$blog->id}/entries/create")],
            'searchable' => true, 'search' => $search, 'sort' => '', 'direction' => 'desc', 'page' => $found->currentPage(), 'lastPage' => $found->lastPage(),
        ]);
    }

    public function create(int $blog)
    {
        return $this->editor(BlogsController::mine($blog), new BlogEntry(['notify' => true]));
    }

    public function edit(int $blog, int $entry)
    {
        $blog = BlogsController::mine($blog);

        return $this->editor($blog, $blog->entries()->findOrFail($entry));
    }

    public function store(Request $request, int $blog, Uploads $uploads)
    {
        $blog = BlogsController::mine($blog);
        $entry = new BlogEntry;
        $entry->blog_id = $blog->id;
        $this->keep($blog, $entry, $request, $uploads);

        return redirect("/admin/blogs/{$blog->id}/entries/{$entry->id}/edit");
    }

    public function update(Request $request, int $blog, int $entry, Uploads $uploads)
    {
        $blog = BlogsController::mine($blog);
        $this->keep($blog, $blog->entries()->findOrFail($entry), $request, $uploads);

        return back();
    }

    public function destroy(int $blog, int $entry, Uploads $uploads)
    {
        $blog = BlogsController::mine($blog);
        $entry = $blog->entries()->findOrFail($entry);
        $files = array_filter([$entry->pdf_id, $entry->image_id]);
        $entry->delete();
        array_map($uploads->drop(...), $files);
        Notice::success(__('Deleted'));

        return redirect("/admin/blogs/{$blog->id}/entries");
    }

    private function keep(Blog $blog, BlogEntry $entry, Request $request, Uploads $uploads): void
    {
        $unique = Rule::unique('blog_entries')->where('blog_id', $blog->id)->ignore($entry->id);

        if (! $request->filled('slug')) {
            $base = $slug = Str::slug(Str::limit((string) $request->input('title'), 80, '')) ?: 'post';

            for ($i = 2; $blog->entries()->where('slug', $slug)->whereKeyNot($entry->id)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $request->merge(['slug' => $slug]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', $unique],
            'written_on' => ['required', 'date_format:Y-m-d'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:200000'],
            'pdf' => ['nullable', 'file', 'mimetypes:application/pdf', 'max:20480'],
            'picture' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/avif', 'max:20480'],
            'remove_pdf' => ['boolean'],
            'remove_picture' => ['boolean'],
            'published' => ['boolean'],
            'notify' => ['boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:200000'],
        ], [
            'pdf.mimetypes' => __('Choose a PDF.'),
            'pdf.uploaded' => __('That file is bigger than this server accepts (:size).', ['size' => ini_get('upload_max_filesize')]),
        ]);

        $old = [$entry->pdf_id, $entry->image_id];
        $entry->fill(array_intersect_key($data, array_flip(['title', 'slug', 'written_on', 'excerpt', 'body', 'published', 'notify'])));
        $entry->translations = CoursesController::translations($data, BlogEntry::TRANSLATED);

        foreach (['pdf' => 'pdf_id', 'picture' => 'image_id'] as $input => $column) {
            if ($request->hasFile($input)) {
                $entry->$column = $uploads->add($request->file($input));
            } elseif ($request->boolean("remove_$input")) {
                $entry->$column = null;
            }
        }

        $entry->save();
        array_map($uploads->drop(...), array_filter(array_diff(array_filter($old), [$entry->pdf_id, $entry->image_id])));

        if ($entry->published && $entry->notify && ! $entry->notified_at) {
            defer(fn () => app(Blogs::class)->send());
        }

        Notice::success(__('Saved'));
    }

    private function editor(Blog $blog, BlogEntry $entry)
    {
        return Inertia::render('entry', [
            'title' => $entry->exists ? $entry->title : __('New entry'),
            'blog' => ['id' => $blog->id, 'name' => $blog->name],
            'id' => $entry->id,
            'record' => [
                'title' => $entry->title ?? '', 'slug' => $entry->slug ?? '', 'written_on' => $entry->written_on?->format('Y-m-d') ?? '',
                'excerpt' => $entry->excerpt ?? '', 'body' => $entry->body ?? '', 'published' => (bool) $entry->published, 'notify' => (bool) $entry->notify,
                'translations' => CoursesController::words($entry->translations),
            ],
            'pdf' => $entry->pdf?->title,
            'picture' => $entry->image?->thumb_url,
            'sent' => (bool) $entry->published_at,
            // Only those who have the library may put its pictures among the words.
            'library' => auth()->user()->role->editsContent(),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready() && auth()->user()->role->editsContent(),
            'view' => $entry->exists ? url("blogs/{$blog->slug}/{$entry->slug}") : null,
        ]);
    }
}
