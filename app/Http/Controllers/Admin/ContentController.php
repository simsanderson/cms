<?php

namespace App\Http\Controllers\Admin;

use App\Blocks\Blocks;
use App\Blocks\Context;
use App\Blocks\Templates;
use App\Services\Theme;
use App\Blocks\Layouts;
use App\Models\Byline;
use App\Models\Form;
use App\Models\Section;
use App\Models\Media;
use App\Models\Page;
use App\Models\Revision;
use App\Models\SavedBlock;
use App\Services\ContentSharing;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Support\Act;
use App\Support\Audience;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use App\Models\Setting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

/** What pages and posts share: a list, and a writing screen. */
abstract class ContentController extends ListController
{
    /** @var class-string<Model> */
    protected string $model;

    protected string $path;

    /** The public address before the slug. */
    protected string $prefix = '/';

    protected array $searchable = ['title'];

    abstract protected function newLabel(): string;

    protected function who(Model $record): string
    {
        return Audience::options()[$record->audience ?? 'all'] ?? __('a level that was removed');
    }

    /** @return array<string, mixed> rules for what only this kind has */
    protected function extraRules(): array
    {
        return [];
    }

    protected function query(Request $request): Builder
    {
        return $this->model::query();
    }

    protected function headerActions(): array
    {
        return [Act::go($this->newLabel(), $this->path.'/create')];
    }

    protected function actions(Model $record): array
    {
        $user = auth()->user();
        $sites = $user->can('sites') ? $user->reachableSites()->orderBy('name')->pluck('name', 'id')->all() : [];

        return [
            Act::go(__('Edit'), "{$this->path}/{$record->id}/edit"),
            $record->blocks !== null ? Act::go(__('Page builder'), "{$this->path}/{$record->id}/builder") : null,
            Act::go(__('View'), url($this->prefix.$record->slug), true),
            $sites ? Act::form(__('Send to sites'), "{$this->path}/{$record->id}/send", [
                Field::make('about', __('What happens'), 'note', help: __('A new copy arrives there as a draft. Sending again replaces the words and pictures of their copy.')),
                Field::make('sites', __('Sites'), 'multiselect', $sites),
            ], ['sites' => []], submit: __('Send')) : null,
            // For someone to read it before it is public, without signing in.
            ! $record->published || $record->draft !== null ? Act::copy(__('Copy preview link'), \Illuminate\Support\Facades\URL::temporarySignedRoute('preview.'.trim(basename($this->path)), now()->addDays(14), ['id' => $record->id])) : null,
            Act::send(__('Copy'), "{$this->path}/{$record->id}/copy"),
            Act::delete("{$this->path}/{$record->id}", __('Move :name to the trash? It can be brought back from there.', ['name' => $record->title])),
        ];
    }

    /** The same again as a draft, to make next month's from this one. */
    public function copy(int $id)
    {
        $record = $this->model::findOrFail($id);
        $copy = $record->replicate(['is_home', 'source_site_id', 'source_id', 'draft', 'design_draft', 'published_at', 'publish_at']);
        $copy->title = mb_substr(__(':name (copy)', ['name' => $record->title]), 0, 200);
        // Work not yet published is what the writer last saw, so it goes with the copy.
        $copy->blocks = $record->draft ?? $record->blocks;
        $copy->published = false;

        $base = mb_substr($record->slug, 0, 180).'-copy';

        for ($copy->slug = $base, $n = 2; $this->model::where('slug', $copy->slug)->exists(); $n++) {
            $copy->slug = "$base-$n";
        }

        $copy->save();
        Notice::success(__('Copied. The copy is a draft.'));

        return redirect("{$this->path}/{$copy->id}/edit");
    }

    /** A published page whose address changed is still found at the old one. */
    private function leaveForwarding(string $from, string $to): void
    {
        $from = mb_strtolower(trim($this->prefix.$from, '/'));
        $to = '/'.trim($this->prefix.$to, '/');
        $list = Setting::group('redirects')['list'] ?? [];
        // The new address is a real page now, and what led to the old one goes straight to it.
        unset($list[mb_strtolower(trim($to, '/'))]);
        $list = array_map(fn (string $target) => $target === '/'.$from ? $to : $target, $list);
        $list[$from] = $to;
        Setting::saveGroup('redirects', ['list' => $list]);
    }

    public function send(Request $request, int $id, ContentSharing $sharing)
    {
        $record = $this->model::findOrFail($id);
        $data = $request->validate(['sites' => ['required', 'array'], 'sites.*' => ['integer']]);
        $sent = $refused = [];

        foreach ($request->user()->reachableSites()->whereKey($data['sites'])->get() as $site) {
            $status = $sharing->send($site, $record);

            if ($status >= 200 && $status < 300) {
                $sent[] = $site->name;
            } else {
                $refused[] = $site->name.': '.match ($status) {
                    403 => __('it has to allow this one to send pages and posts (Connected Sites, Edit there)'),
                    0 => __('it did not answer'),
                    default => __('it answered with error :code', ['code' => $status]),
                };
            }
        }

        if ($refused) {
            Notice::error(__('Not sent'), implode('; ', $refused));
        }

        if ($sent) {
            Notice::success(__('Sent to :names', ['names' => implode(', ', $sent)]));
        }

        return back();
    }

    public function create()
    {
        return $this->editor(new $this->model);
    }

    public function edit(int $id)
    {
        return $this->editor($this->model::findOrFail($id));
    }

    public function store(Request $request)
    {
        $record = new $this->model;
        $this->keep($record, $this->validated($request));
        Notice::success(__('Saved'));

        return redirect("{$this->path}/{$record->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $record = $this->model::findOrFail($id);
        [$was, $public] = [$record->slug, $record->published];
        $this->keep($record, $this->validated($request, $record), $request->boolean('design_later'));

        if ($public && $record->slug !== $was) {
            $this->leaveForwarding($was, $record->slug);
        }

        Notice::success(__('Saved'));

        return back();
    }

    /** Saves, with the translations: each is marked with the words it was made from. */
    private function keep(Model $record, array $data, bool $designLater = false): void
    {
        $sent = $data['translations'] ?? [];
        unset($data['translations']);
        if (isset($data['blocks'])) {
            $data['blocks'] = Blocks::clean($data['blocks']);
        }

        if (array_key_exists('design', $data)) {
            $bad = [];
            $data['design'] = Theme::clean($data['design'], $bad) ?: null;

            if ($bad !== []) {
                throw ValidationException::withMessages(collect($bad)->mapWithKeys(fn (string $name) => ["design.$name" => __('This value does not fit here. Nothing was saved.')])->all());
            }
        }

        if (array_key_exists('design', $data)) {
            // On a page people can read, the new design may wait; an empty one is still a change.
            if ($designLater && $record->published) {
                $record->design_draft = $data['design'] ?? [];
                unset($data['design']);
            } else {
                $record->design_draft = null;
            }
        }

        // Sent with the sender's offset, kept as the same moment here. Left empty, it stays as it was.
        if (array_key_exists('published_at', $data)) {
            if (filled($data['published_at'])) {
                $data['published_at'] = Carbon::parse($data['published_at'])->setTimezone(config('app.timezone'));
            } else {
                unset($data['published_at']);
            }
        }

        // Pages wait in the same way, but leaving it empty means no time at all.
        if (array_key_exists('publish_at', $data)) {
            $data['publish_at'] = filled($data['publish_at']) ? Carbon::parse($data['publish_at'])->setTimezone(config('app.timezone')) : null;
        }

        $record->fill($data);
        $kept = $record->translations ?? [];
        $places = Blocks::words($record->blocks);

        foreach (array_keys(Languages::others()) as $code) {
            if (! array_key_exists($code, $sent)) {
                continue;
            }

            $now = array_filter(array_intersect_key($sent[$code] ?? [], array_flip($record::TRANSLATED)), fn ($text) => filled($text));

            // Words for blocks that are gone go with them.
            if ($blocks = array_filter(array_intersect_key($sent[$code]['blocks'] ?? [], $places), 'filled')) {
                $now['blocks'] = $blocks;
            }

            if ($now === []) {
                unset($kept[$code]);

                continue;
            }

            $before = array_intersect_key($kept[$code] ?? [], array_flip([...$record::TRANSLATED, 'blocks']));
            $changed = $now != $before || ! empty($sent[$code]['current']);
            $kept[$code] = $now + ['mark' => $changed ? $record->wordsMark() : ($kept[$code]['mark'] ?? null)];
        }

        $record->translations = $kept ?: null;

        // Back in the writing box, a draft of blocks has nothing to belong to.
        if ($record->blocks === null) {
            $record->draft = null;
        }

        $record->save();
    }

    /** Fills a language's boxes from the original, without saving. */
    public function translate(Request $request, MachineTranslator $translator)
    {
        $data = $request->validate([
            'locale' => ['required', Rule::in(array_keys(Languages::others()))],
            'title' => ['required', 'string', 'max:200'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'blocks' => ['nullable', 'array', 'max:2000'],
            'blocks.*' => ['string', 'max:100000'],
        ]);
        set_time_limit(180);

        try {
            $words = array_filter(Arr::only($data, ['title', 'excerpt', 'body']), fn ($text) => filled($text));
            // Block wording is keyed by its place; the mark keeps it apart from the title and body.
            foreach ($data['blocks'] ?? [] as $place => $text) {
                $words['@'.$place] = $text;
            }

            $done = [];

            foreach (array_chunk($words, MachineTranslator::PER_REQUEST, true) as $batch) {
                $done += $translator->several($batch, $data['locale']);
            }

            if (count($done) < count($words)) {
                return response()->json(['message' => __('Some of it could not be translated. Try again, or write it yourself.')], 422);
            }

            $blocks = [];

            foreach ($done as $key => $text) {
                if (str_starts_with((string) $key, '@')) {
                    $blocks[substr($key, 1)] = $text;
                    unset($done[$key]);
                }
            }

            return response()->json($done + ($blocks ? ['blocks' => $blocks] : []));
        } catch (Throwable $e) {
            report($e);

            return response()->json(['message' => $e->getMessage()], 422);
        }
    }

    public function destroy(int $id)
    {
        $this->model::findOrFail($id)->delete();
        Notice::success(__('Moved to the trash'));

        return redirect($this->path);
    }

    /** The full-screen builder, for a page or post already made of blocks. */
    public function builder(int $id)
    {
        $record = $this->model::findOrFail($id);

        if ($record->blocks === null) {
            return redirect("{$this->path}/{$record->id}/edit");
        }

        return Inertia::render('builder', [
            'title' => $record->title,
            'path' => "{$this->path}/{$record->id}",
            'view' => url($this->prefix.$record->slug),
            'published' => (bool) $record->published,
            'drafted' => $record->draft !== null,
            // Work goes on from the draft, where there is one.
            'blocks' => Blocks::clean($record->draft ?? $record->blocks),
            'blockTypes' => Blocks::describe(),
            'library' => self::library(),
            'forms' => Form::orderBy('name')->get(['name', 'slug']),
            // The preview is dressed as the public page is.
            'styles' => view('theme-tokens', ['design' => $record->design])->render().view('site-styles')->render().view('block-styles')->render(),
        ]);
    }

    public function saveBlocks(Request $request, int $id)
    {
        $record = $this->model::findOrFail($id);
        $sent = $request->validate(['blocks' => ['present', 'array', 'max:'.Blocks::MAX]])['blocks'];
        $clean = Blocks::clean($sent);

        // Rather than quietly losing what would not fit.
        if (Blocks::count($clean) !== Blocks::count($sent)) {
            throw ValidationException::withMessages(['blocks' => __('Too many blocks, or blocks nested too deeply. Nothing was saved.')]);
        }

        // A page people can read keeps showing what it did until this is published.
        if ($record->published && ! $request->boolean('publish')) {
            $record->draft = $clean;
            $record->save();
            Notice::success(__('Draft saved. The public page is unchanged.'));

            return back();
        }

        // Publish from the builder puts a page that was never public in front of people.
        if ($request->boolean('publish')) {
            $record->published = true;
        }

        $record->draft = null;
        $record->blocks = $clean;
        $places = Blocks::words($clean);
        $translations = $record->translations;

        // Words for blocks that are gone go with them.
        foreach ($translations ?? [] as $code => $one) {
            if (isset($one['blocks'])) {
                $translations[$code]['blocks'] = array_intersect_key($one['blocks'], $places);
            }
        }

        $record->translations = $translations;
        $record->save();
        Notice::success($record->published ? __('Published') : __('Saved'));

        return back();
    }

    public function discardDraft(int $id)
    {
        $record = $this->model::findOrFail($id);
        $record->draft = null;
        $record->save();
        Notice::success(__('Draft thrown away'));

        return back();
    }

    /** The page as it will look once the draft is published. */
    public function preview(int $id)
    {
        $record = $this->model::findOrFail($id);

        $copy = $record->draft === null ? [] : ['blocks' => $record->draft];

        return $this->shownAs($record, $record->design_draft === null ? $copy : $copy + ['design' => $record->design_draft]);
    }

    public function version(int $id, int $revision)
    {
        $record = $this->model::findOrFail($id);

        return $this->shownAs($record, $record->revisions()->findOrFail($revision)->data);
    }

    public function restore(int $id, int $revision)
    {
        $record = $this->model::findOrFail($id);
        $data = $record->revisions()->findOrFail($revision)->data;

        $record->fill($data);
        $record->draft = null;
        $record->design_draft = null;
        $record->save();
        Notice::success(__('Brought back'));

        return back();
    }

    /** Nothing is saved: a copy is dressed with other words and drawn, marked as not public. */
    private function shownAs(Model $record, array $data)
    {
        $copy = (clone $record)->fill($data + ['published' => false]);

        return response()->view($copy instanceof Page ? 'page' : 'blog.show', [$copy instanceof Page ? 'page' : 'post' => $copy])
            ->header('Cache-Control', 'no-store, private');
    }

    /** What has been kept for later, and the pages that come ready made. */
    public static function library(): array
    {
        return [
            'saved' => SavedBlock::orderBy('name')->get()->map(fn (SavedBlock $one) => ['id' => $one->id, 'name' => $one->name, 'kind' => $one->kind, 'blocks' => Blocks::clean($one->blocks)])->all(),
            'layouts' => Layouts::all(),
        ];
    }

    public function draw(Request $request)
    {
        $data = $request->validate(['blocks' => ['required', 'array', 'max:1'], 'template' => ['nullable', Rule::in(Templates::TYPES)]]);
        $context = isset($data['template']) ? Templates::sample($data['template']) : [];

        return response()->json(['html' => Context::with($context, fn () => Blocks::render($data['blocks'], editing: true))]);
    }

    private function editor(Model $record)
    {
        $post = ! $record instanceof Page;

        return Inertia::render('editor', [
            'title' => $record->exists ? $record->title : $this->newLabel(),
            'path' => $this->path,
            'prefix' => $this->prefix,
            'kind' => $post ? 'post' : 'page',
            'id' => $record->id,
            'record' => [
                'title' => $record->title ?? '', 'slug' => $record->slug ?? '', 'body' => $record->body ?? '', 'blocks' => $record->blocks,
                'design' => (object) Theme::clean($record->design_draft ?? $record->design),
                'design_later' => $record->design_draft !== null,
                'excerpt' => $record->excerpt ?? '',
                'search_title' => $record->search_title ?? '', 'search_description' => $record->search_description ?? '',
                'section_id' => (string) $record->section_id, 'byline_id' => (string) $record->byline_id, 'published_at' => $record->published_at?->toIso8601String() ?? '',
                'publish_at' => $record->publish_at?->toIso8601String() ?? '',
                'published' => (bool) $record->published,
                'is_home' => (bool) $record->is_home, 'image_id' => $record->image_id, 'audience' => $record->audience ?? 'all',
                'translations' => (object) collect(Languages::others())->map(fn ($name, $code) => [
                    'title' => $record->translations[$code]['title'] ?? '', 'excerpt' => $record->translations[$code]['excerpt'] ?? '',
                    'body' => $record->translations[$code]['body'] ?? '', 'current' => false,
                    'blocks' => (object) ($record->translations[$code]['blocks'] ?? []),
                ])->all(),
            ],
            'sections' => $post ? Section::orderBy('position')->orderBy('name')->get(['id', 'name']) : [],
            'bylines' => $post ? Byline::orderBy('name')->get(['id', 'name']) : [],
            'audiences' => collect(Audience::options())->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'languages' => (object) Languages::others(),
            'behind' => array_keys(array_filter($record->translations ?? [], fn ($one) => ($one['mark'] ?? null) !== $record->wordsMark())),
            'machine' => MachineTranslator::ready(),
            'image' => $record->image_id ? Media::find($record->image_id)?->only(['id', 'thumb_url', 'title']) : null,
            'forms' => Form::orderBy('name')->get(['name', 'slug']),
            'blockTypes' => Blocks::describe(),
            'designFields' => Theme::fields(),
            'designInherited' => Theme::current(),
            'library' => self::library(),
            'view' => $record->exists ? url($this->prefix.$record->slug) : null,
            'drafted' => $record->draft !== null,
            'history' => $record->exists ? $record->revisions()->with('user:id,name')->latest('id')->get()->map(fn (Revision $one) => [
                'id' => $one->id,
                'when' => $one->created_at->translatedFormat('j M Y, H:i'),
                'who' => $one->user?->name,
            ])->all() : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Model $record = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'slug' => array_filter([
                'required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/',
                Rule::unique((new $this->model)->getTable())->ignore($record),
                $this->model === Page::class ? Rule::notIn(Page::reserved()) : null,
            ]),
            'body' => ['nullable', 'string'],
            'search_title' => ['sometimes', 'nullable', 'string', 'max:70'],
            'search_description' => ['sometimes', 'nullable', 'string', 'max:200'],
            'blocks' => ['sometimes', 'nullable', 'array', 'max:'.Blocks::MAX],
            'published' => ['boolean'],
            'audience' => ['sometimes', Rule::in([...array_keys(Audience::options()), $record?->audience ?? 'all'])],
            'image_id' => ['nullable', 'exists:media,id'],
            'design' => ['sometimes', 'nullable', 'array'],
            'translations' => ['array'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string'],
            'translations.*.blocks' => ['array', 'max:2000'],
            'translations.*.blocks.*' => ['nullable', 'string', 'max:100000'],
            'translations.*.current' => ['boolean'],
        ] + $this->extraRules());
    }

    protected function filters(): array
    {
        return ['published' => $this->publishedFilter()];
    }
}
