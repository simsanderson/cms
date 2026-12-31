<?php

namespace App\Http\Controllers\Admin;

use App\Models\Sermon;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Act;
use App\Support\Bible;
use App\Support\Notice;
use App\Support\SermonSection;
use App\Support\VideoLink;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/** The sermons. */
class SermonsController extends ListController
{
    protected array $searchable = ['title', 'speaker', 'series', 'passage'];

    protected array $sortable = ['preached_on', 'title', 'speaker', 'series'];

    protected string $defaultSort = 'preached_on';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return SermonSection::name();
    }

    protected function query(Request $request): Builder
    {
        return Sermon::query();
    }

    protected function columns(): array
    {
        return array_filter([
            'preached_on' => __('Date'), 'title' => __('Title'), 'speaker' => SermonSection::label('speaker'),
            'passage' => SermonSection::shows('passage') ? SermonSection::label('passage') : null,
            'series' => SermonSection::label('series'), 'published' => __('Published'),
        ]);
    }

    protected function cells(Model $sermon): array
    {
        return [
            'preached_on' => $sermon->preached_on->translatedFormat('j M Y'), 'title' => $sermon->title, 'speaker' => $sermon->speaker,
            'passage' => $sermon->passage, 'series' => $sermon->series, 'published' => $sermon->published,
        ];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('New sermon'), '/admin/sermons/create')];
    }

    protected function actions(Model $sermon): array
    {
        return [
            Act::go(__('Edit'), "/admin/sermons/{$sermon->id}/edit"),
            Act::go(__('View'), SermonSection::url('/'.$sermon->slug), true),
            Act::delete("/admin/sermons/{$sermon->id}", __('Delete :name?', ['name' => $sermon->title])),
        ];
    }

    public function create()
    {
        return $this->editor(new Sermon);
    }

    public function edit(int $id)
    {
        return $this->editor(Sermon::findOrFail($id));
    }

    public function store(Request $request)
    {
        $sermon = $this->keep(new Sermon, $request);

        return redirect("/admin/sermons/{$sermon->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $this->keep(Sermon::findOrFail($id), $request);

        return back();
    }

    public function destroy(int $id)
    {
        Sermon::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(Sermon $sermon, Request $request): Sermon
    {
        if (! $request->filled('slug')) {
            $base = $slug = Str::slug(Str::limit((string) $request->input('title'), 80, '')) ?: 'sermon';

            for ($i = 2; Sermon::where('slug', $slug)->whereKeyNot($sermon->id)->exists(); $i++) {
                $slug = "$base-$i";
            }

            $request->merge(['slug' => $slug]);
        }

        // Sermons are open to all, so their files have to be too.
        $file = fn (string $type) => ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', $type)->where('disk', '!=', 'local'))];

        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('sermons')->ignore($sermon->id)],
            'preached_on' => ['required', 'date_format:Y-m-d'],
            'speaker' => ['nullable', 'string', 'max:120'],
            'passage' => ['nullable', 'string', 'max:120'],
            'series' => ['nullable', 'string', 'max:120'],
            'service' => ['nullable', 'string', 'max:120'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'video_url' => ['nullable', 'string', 'max:500', function (string $name, mixed $value, Closure $fail) {
                if (! VideoLink::embed($value)) {
                    $fail(__('Use the address of a YouTube or Vimeo video.'));
                }
            }],
            'audio_url' => ['nullable', 'url:http,https', 'max:500'],
            'video_id' => $file('video/%'),
            'audio_id' => $file('audio/%'),
            'pdf_id' => $file('application/pdf'),
            'image_id' => $file('image/%'),
            'published' => ['boolean'],
            'translations' => ['nullable', 'array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
        ], [
            'video_id.exists' => __('Choose a video file that is open to everyone.'),
            'audio_id.exists' => __('Choose a sound file that is open to everyone.'),
            'pdf_id.exists' => __('Choose a PDF that is open to everyone.'),
        ]);

        $sermon->fill(array_diff_key($data, ['translations' => 1]));
        $sermon->translations = CoursesController::translations($data, Sermon::TRANSLATED);
        $sermon->save();
        Notice::success(__('Saved'));

        return $sermon;
    }

    private function editor(Sermon $sermon)
    {
        $known = fn (string $column) => Sermon::whereNotNull($column)->distinct()->orderBy($column)->pluck($column)->all();
        $file = fn ($media) => $media?->only(['id', 'title', 'ext']);

        return Inertia::render('sermon', [
            'title' => $sermon->exists ? $sermon->title : __('New sermon'),
            'id' => $sermon->id,
            'record' => [
                ...collect(['title', 'slug', 'speaker', 'passage', 'series', 'service', 'excerpt', 'body', 'video_url', 'audio_url'])
                    ->mapWithKeys(fn (string $name) => [$name => $sermon->getAttribute($name) ?? ''])->all(),
                'preached_on' => $sermon->preached_on?->format('Y-m-d') ?? '',
                'video_id' => $sermon->video_id, 'audio_id' => $sermon->audio_id, 'pdf_id' => $sermon->pdf_id, 'image_id' => $sermon->image_id,
                'published' => (bool) $sermon->published, 'translations' => CoursesController::words($sermon->translations),
            ],
            'files' => ['video_id' => $file($sermon->video), 'audio_id' => $file($sermon->audio), 'pdf_id' => $file($sermon->pdf)],
            'image' => $sermon->image?->only(['id', 'title', 'thumb_url']),
            'known' => collect(['speaker', 'series', 'service'])->mapWithKeys(fn (string $name) => [$name => $known($name)]),
            'book' => $sermon->book ? Bible::books()[$sermon->book] : null,
            'languages' => (object) Languages::others(),
            'machine' => MachineTranslator::ready(),
            'view' => $sermon->exists ? SermonSection::url('/'.$sermon->slug) : null,
            'labels' => collect(SermonSection::LABELS)->mapWithKeys(fn (string $key) => [$key => SermonSection::label($key)]),
            'shows' => collect(SermonSection::OPTIONAL)->mapWithKeys(fn (string $key) => [$key => SermonSection::shows($key)]),
            'usualService' => SermonSection::label('service') === __('Service'),
        ]);
    }

    protected function about(): ?string
    {
        return __('Recorded messages, by date.');
    }
}
