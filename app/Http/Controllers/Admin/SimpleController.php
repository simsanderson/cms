<?php

namespace App\Http\Controllers\Admin;

use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** A list whose records are added, changed and removed with a small form. */
abstract class SimpleController extends ListController
{
    /** @var class-string<Model> */
    protected string $model;

    protected string $path;

    protected array $searchable = ['name'];

    protected array $sortable = ['name'];

    abstract protected function newLabel(): string;

    /** @return array<int, array<string, mixed>> */
    abstract protected function fields(): array;

    /** @return array<string, mixed> the form's values for a record, or for a new one */
    abstract protected function values(?Model $record): array;

    /** @return array<string, mixed> */
    abstract protected function rules(?Model $record): array;

    /** What the record's columns are filled from. */
    protected function prepared(array $data): array
    {
        return $data;
    }

    /** Saves what the form holds beyond the record's own columns. */
    protected function saveRelations(Model $record, array $data): void {}

    protected function headerActions(): array
    {
        return [Act::form($this->newLabel(), $this->path, $this->fields(), $this->values(null))];
    }

    protected function actions(Model $record): array
    {
        $url = "{$this->path}/{$record->getKey()}";

        return [
            Act::form(__('Edit'), $url, $this->fields(), $this->values($record), 'put', heading: __('Edit :name', ['name' => $record->name ?? $record->code ?? $record->getKey()])),
            Act::delete($url, __('Delete :name?', ['name' => $record->name])),
        ];
    }

    public function store(Request $request)
    {
        return $this->save($request, new $this->model);
    }

    public function update(Request $request, int $id)
    {
        return $this->save($request, $this->model::findOrFail($id));
    }

    public function destroy(int $id)
    {
        $this->model::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function save(Request $request, Model $record)
    {
        $data = $request->validate($this->rules($record->exists ? $record : null));
        $record->fill($this->prepared($data))->save();
        $this->saveRelations($record, $data);
        Notice::success(__('Saved'));

        return back();
    }
}
