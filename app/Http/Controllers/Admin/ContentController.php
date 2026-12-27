<?php

namespace App\Http\Controllers\Admin;

use App\Models\Form;
use App\Models\Media;
use App\Models\Page;
use App\Services\ContentSharing;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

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
            Act::go(__('View'), url($this->prefix.$record->slug), true),
            $sites ? Act::form(__('Send to sites'), "{$this->path}/{$record->id}/send", [
                Field::make('about', __('What happens'), 'note', help: __('A new copy arrives there as a draft. Sending again replaces the words and pictures of their copy.')),
                Field::make('sites', __('Sites'), 'multiselect', $sites),
            ], ['sites' => []], submit: __('Send')) : null,
            Act::delete("{$this->path}/{$record->id}", __('Delete :name?', ['name' => $record->title])),
        ];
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
        $record = $this->model::create($this->validated($request));
        Notice::success(__('Saved'));

        return redirect("{$this->path}/{$record->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $record = $this->model::findOrFail($id);
        $record->update($this->validated($request, $record));
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(int $id)
    {
        $this->model::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return redirect($this->path);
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
                'title' => $record->title ?? '', 'slug' => $record->slug ?? '', 'body' => $record->body ?? '',
                'excerpt' => $record->excerpt ?? '', 'published' => (bool) $record->published,
                'is_home' => (bool) $record->is_home, 'image_id' => $record->image_id,
            ],
            'image' => $record->image_id ? Media::find($record->image_id)?->only(['id', 'thumb_url', 'title']) : null,
            'forms' => Form::orderBy('name')->get(['name', 'slug']),
            'view' => $record->exists ? url($this->prefix.$record->slug) : null,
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
                $this->model === Page::class ? Rule::notIn(Page::RESERVED) : null,
            ]),
            'body' => ['nullable', 'string'],
            'published' => ['boolean'],
            'image_id' => ['nullable', 'exists:media,id'],
        ] + $this->extraRules());
    }
}
