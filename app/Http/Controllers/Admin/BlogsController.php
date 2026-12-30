<?php

namespace App\Http\Controllers\Admin;

use App\Models\Blog;
use App\Models\BlogFollower;
use App\Models\User;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The blogs: editors see them all, a writer their own. */
class BlogsController extends ListController
{
    protected array $searchable = ['name'];

    protected array $sortable = ['name', 'id'];

    protected string $defaultSort = 'name';

    protected string $defaultDirection = 'asc';

    protected function title(): string
    {
        return __('Blogs');
    }

    protected function query(Request $request): Builder
    {
        return Blog::query()->with('writer')->withCount(['entries', 'followers as following' => fn ($query) => $query->whereNotNull('confirmed_at')])
            ->when(! Gate::allows('content'), fn ($query) => $query->where('user_id', $request->user()->id));
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'writer' => __('Writer'), 'entries' => __('Posts'), 'following' => __('Followers'), 'published' => __('Published')];
    }

    protected function cells(Model $blog): array
    {
        return ['name' => $blog->name, 'writer' => $blog->writer?->name, 'entries' => (string) $blog->entries_count, 'following' => (string) $blog->following, 'published' => $blog->published];
    }

    protected function headerActions(): array
    {
        return Gate::allows('content') ? [Act::go(__('New blog'), '/admin/blogs/create')] : [];
    }

    protected function actions(Model $blog): array
    {
        return [
            Act::go(__('Write'), "/admin/blogs/{$blog->id}/entries"),
            Act::go(__('Edit'), "/admin/blogs/{$blog->id}/edit"),
            Act::go(__('Followers'), "/admin/blogs/{$blog->id}/followers"),
            Act::go(__('View'), url("blogs/{$blog->slug}"), true),
            Gate::allows('content') ? Act::delete("/admin/blogs/{$blog->id}", __('Delete :name, everything written on it and its followers?', ['name' => $blog->name])) : null,
        ];
    }

    /** The blog, for someone who may write on it. */
    public static function mine(int $id): Blog
    {
        $blog = Blog::findOrFail($id);
        abort_unless($blog->writtenBy(auth()->user()), 403);

        return $blog;
    }

    public function create()
    {
        Gate::authorize('content');

        return $this->editor(new Blog);
    }

    public function edit(int $id)
    {
        return $this->editor(self::mine($id));
    }

    public function store(Request $request, \App\Services\Uploads $uploads)
    {
        Gate::authorize('content');
        $blog = $this->keep(new Blog, $request, $uploads);

        return redirect("/admin/blogs/{$blog->id}/edit");
    }

    public function update(Request $request, int $id, \App\Services\Uploads $uploads)
    {
        $this->keep(self::mine($id), $request, $uploads);

        return back();
    }

    public function destroy(int $id, \App\Services\Uploads $uploads)
    {
        Gate::authorize('content');
        $blog = Blog::findOrFail($id);
        $files = $blog->entries()->get()->flatMap(fn ($entry) => [$entry->pdf_id, $entry->image_id])->push($blog->image_id);
        $blog->delete();
        $files->filter()->each(fn (int $file) => $uploads->drop($file));
        Notice::success(__('Deleted'));

        return redirect('/admin/blogs');
    }

    public function followers(Request $request, int $id)
    {
        $blog = self::mine($id);
        $search = trim((string) $request->query('search'));
        $found = $blog->followers()->whereNotNull('confirmed_at')
            ->when($search !== '', fn ($query) => $query->where('email', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->orderBy('email')->paginate(50)->withQueryString();

        return Inertia::render('list', [
            'title' => __('Followers of :name', ['name' => $blog->name]),
            'columns' => [['key' => 'email', 'label' => __('Email'), 'sortable' => false], ['key' => 'since', 'label' => __('Since'), 'sortable' => false]],
            'rows' => collect($found->items())->map(fn (BlogFollower $one) => [
                'id' => $one->id,
                'cells' => ['email' => $one->email, 'since' => $one->confirmed_at->translatedFormat('j M Y')],
                'actions' => [Act::send(__('Remove'), "/admin/blogs/{$blog->id}/followers/{$one->id}", 'delete', __('Remove :name? They are not told.', ['name' => $one->email]), true)],
            ]),
            'headerActions' => [Act::go(__('Back'), '/admin/blogs')],
            'searchable' => true, 'search' => $search, 'sort' => '', 'direction' => 'asc', 'page' => $found->currentPage(), 'lastPage' => $found->lastPage(),
        ]);
    }

    public function unfollow(int $id, int $follower)
    {
        self::mine($id)->followers()->findOrFail($follower)->delete();
        Notice::success(__('Removed'));

        return back();
    }

    private function keep(Blog $blog, Request $request, \App\Services\Uploads $uploads): Blog
    {
        $editor = Gate::allows('content');

        if ($editor && ! $request->filled('slug')) {
            $base = $slug = Str::slug(Str::limit((string) $request->input('name'), 80, '')) ?: 'blog';

            for ($i = 2; $slug === 'follow' || Blog::where('slug', $slug)->whereKeyNot($blog->id)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $request->merge(['slug' => $slug]);
        }

        // Its address, who writes it and whether it shows are for editors to say.
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'about' => ['nullable', 'string', 'max:1000'],
            'picture' => ['nullable', 'file', 'mimetypes:image/jpeg,image/png,image/gif,image/webp,image/avif', 'max:20480'],
            'remove_picture' => ['boolean'],
        ] + ($editor ? [
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'not_in:follow', Rule::unique('blogs')->ignore($blog->id)],
            'user_id' => ['nullable', 'integer', Rule::in($this->staff()->pluck('id')->all())],
            'published' => ['boolean'],
        ] : []));

        $old = $blog->image_id;
        $blog->fill(array_diff_key($data, ['picture' => 1, 'remove_picture' => 1]));

        if ($request->hasFile('picture')) {
            $blog->image_id = $uploads->add($request->file('picture'));
        } elseif ($request->boolean('remove_picture')) {
            $blog->image_id = null;
        }

        $blog->save();

        if ($old && $old !== $blog->image_id) {
            $uploads->drop($old);
        }

        Notice::success(__('Saved'));

        return $blog;
    }

    private function staff(): \Illuminate\Support\Collection
    {
        return User::where('role', '!=', 'member')->orderBy('name')->get();
    }

    private function editor(Blog $blog)
    {
        return Inertia::render('blog', [
            'title' => $blog->exists ? $blog->name : __('New blog'),
            'id' => $blog->id,
            'editor' => Gate::allows('content'),
            'record' => [
                'name' => $blog->name ?? '', 'slug' => $blog->slug ?? '', 'about' => $blog->about ?? '',
                'user_id' => $blog->user_id ?? '', 'published' => (bool) $blog->published,
            ],
            'picture' => $blog->image?->thumb_url,
            'staff' => Gate::allows('content') ? $this->staff()->map->only(['id', 'name'])->values() : [],
            'view' => $blog->exists ? url("blogs/{$blog->slug}") : null,
        ]);
    }

    protected function about(): ?string
    {
        return __('Each writer’s own blog or letter.');
    }
}
