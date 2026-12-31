<?php

namespace App\Http\Controllers\Admin;

use App\Models\Lesson;
use App\Models\Media;
use App\Models\Video;
use App\Services\FileAccess;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Act;
use App\Support\Notice;
use App\Support\VideoLink;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The videos in the library. */
class VideosController extends ListController
{
    protected array $searchable = ['title', 'speaker', 'topic'];

    protected array $sortable = ['id', 'title', 'topic', 'speaker'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Video library');
    }

    protected function query(Request $request): Builder
    {
        return Video::query();
    }

    protected function columns(): array
    {
        return ['title' => __('Title'), 'topic' => __('Topic'), 'speaker' => __('Speaker'), 'published' => __('Published')];
    }

    protected function cells(Model $video): array
    {
        return ['title' => $video->title, 'topic' => $video->topic, 'speaker' => $video->speaker, 'published' => $video->published];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('New video'), '/admin/videos/create')];
    }

    protected function actions(Model $video): array
    {
        return [
            Act::go(__('Edit'), "/admin/videos/{$video->id}/edit"),
            Act::go(__('View'), url("library/{$video->slug}"), true),
            Act::delete("/admin/videos/{$video->id}", __('Delete :name?', ['name' => $video->title])),
        ];
    }

    public function create()
    {
        return $this->editor(new Video);
    }

    public function edit(int $id)
    {
        return $this->editor(Video::findOrFail($id));
    }

    public function store(Request $request, FileAccess $files)
    {
        $video = $this->keep(new Video, $request, $files);

        return redirect("/admin/videos/{$video->id}/edit");
    }

    public function update(Request $request, int $id, FileAccess $files)
    {
        $this->keep(Video::findOrFail($id), $request, $files);

        return back();
    }

    public function destroy(int $id)
    {
        Video::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(Video $video, Request $request, FileAccess $files): Video
    {
        if (! $request->filled('slug')) {
            $base = $slug = Str::slug(Str::limit((string) $request->input('title'), 80, '')) ?: 'video';

            for ($i = 2; Video::where('slug', $slug)->whereKeyNot($video->id)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $request->merge(['slug' => $slug]);
        }

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            // Those two words are the library's own addresses.
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', 'not_in:subscribe,subscribed,cancel', Rule::unique('videos')->ignore($video->id)],
            'body' => ['nullable', 'string', 'max:100000'],
            'speaker' => ['nullable', 'string', 'max:120'],
            'topic' => ['nullable', 'string', 'max:120'],
            'lesson_id' => ['nullable', 'integer', Rule::exists('lessons', 'id')->where(fn ($query) => $query->whereNotNull('video_url')->orWhereNotNull('video_id'))],
            'video_url' => ['nullable', Rule::requiredIf(fn () => ! $request->filled('lesson_id') && ! $request->filled('video_id')), 'string', 'max:500', function (string $name, mixed $value, Closure $fail) {
                if (! VideoLink::embed($value)) {
                    $fail(__('Use the address of a YouTube or Vimeo video.'));
                }
            }],
            'video_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'video/%')), function (string $name, mixed $value, Closure $fail) {
                if ($used = FileAccess::publicUse((int) $value)) {
                    $fail(__('“:name” shows this file to everyone. Upload another copy for the library.', ['name' => $used]));
                }
            }],
            'image_id' => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%')->where('disk', '!=', 'local'))],
            'published' => ['boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ], [
            'video_url.required' => __('Give a link or choose a video file.'),
            'video_id.exists' => __('Choose a video file.'),
        ]);

        // One place to keep it: the lesson's, where there is one.
        if (! empty($data['lesson_id'])) {
            $data['video_url'] = $data['video_id'] = null;
        }

        $video->fill(array_diff_key($data, ['translations' => 1]));
        $video->unsetRelation('lesson');
        $video->translations = CoursesController::translations($data, ['title', 'body']);

        // A public address to the file would let anyone watch it.
        if (($media = $video->video_id ? Media::find($video->video_id) : null) && $media->disk !== 'local') {
            $files->set($media, 'staff');
        }

        $video->save();
        Notice::success(__('Saved'));

        return $video;
    }

    private function editor(Video $video)
    {
        $words = fn (string $column) => Video::whereNotNull($column)->distinct()->orderBy($column)->pluck($column)->all();

        return Inertia::render('video', [
            'title' => $video->exists ? $video->title : __('New video'),
            'id' => $video->id,
            'record' => [
                'lesson_id' => $video->lesson_id, 'title' => $video->title ?? '', 'slug' => $video->slug ?? '', 'body' => $video->body ?? '', 'speaker' => $video->speaker ?? '',
                'topic' => $video->topic ?? '', 'video_url' => $video->lesson_id ? '' : ($video->video_url ?? ''), 'video_id' => $video->lesson_id ? null : $video->video_id, 'image_id' => $video->image_id,
                'published' => (bool) $video->published, 'translations' => CoursesController::words($video->translations),
            ],
            'video' => $video->lesson_id ? null : $video->video?->only(['id', 'title', 'ext']),
            'lessons' => Lesson::with('course')->where(fn ($query) => $query->whereNotNull('video_url')->orWhereNotNull('video_id'))->get()
                ->map(fn (Lesson $lesson) => ['id' => $lesson->id, 'label' => $lesson->course->title.' › '.$lesson->title])
                ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values(),
            'image' => $video->image?->only(['id', 'title', 'thumb_url']),
            'topics' => $words('topic'),
            'speakers' => $words('speaker'),
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $video->exists ? url("library/{$video->slug}") : null,
        ]);
    }

    protected function filters(): array
    {
        $topics = Video::whereNotNull('topic')->distinct()->orderBy('topic')->pluck('topic');

        return [
            'topic' => ['label' => __('Topic'), 'options' => $topics->mapWithKeys(fn (string $one) => [$one => $one])->all(),
                'apply' => fn ($query, string $value) => $query->where('topic', $value)],
            'published' => $this->publishedFilter(),
        ];
    }

    protected function about(): ?string
    {
        return __('The video library.');
    }
}
