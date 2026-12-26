<?php

namespace App\Http\Controllers\Admin;

use App\Models\Form;
use App\Models\FormEntry;
use App\Models\User;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class FormsController extends ListController
{
    protected array $searchable = ['name'];

    protected array $sortable = ['name'];

    protected function title(): string
    {
        return __('Forms');
    }

    protected function query(Request $request): Builder
    {
        return Form::query()->withCount(['entries', 'entries as unread_count' => fn ($query) => $query->whereNull('read_at')]);
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'code' => __('Code for a page'), 'entries' => __('Entries'), 'unread' => __('Unread'), 'open' => __('Open')];
    }

    protected function cells(Model $form): array
    {
        return ['name' => $form->name, 'code' => "[form:{$form->slug}]", 'entries' => $form->entries_count, 'unread' => $form->unread_count, 'open' => $form->open];
    }

    protected function headerActions(): array
    {
        return [Act::go(__('New form'), '/admin/forms/create')];
    }

    protected function actions(Model $form): array
    {
        return [
            Act::go(__('Entries'), "/admin/forms/{$form->id}/entries"),
            Act::go(__('Edit'), "/admin/forms/{$form->id}/edit"),
            Act::go(__('View'), url('/form/'.$form->slug), true),
            Act::delete("/admin/forms/{$form->id}", __('Delete :name and all its entries?', ['name' => $form->name])),
        ];
    }

    public function create()
    {
        return $this->editor(new Form([
            'open' => true,
            'notify' => [auth()->id()],
            'fields' => [
                ['key' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true, 'options' => []],
                ['key' => 'email', 'label' => __('Email'), 'type' => 'email', 'required' => true, 'options' => []],
                ['key' => 'message', 'label' => __('Message'), 'type' => 'textarea', 'required' => true, 'options' => []],
            ],
        ]));
    }

    public function edit(int $id)
    {
        return $this->editor(Form::findOrFail($id));
    }

    public function store(Request $request)
    {
        $form = Form::create($this->validated($request));
        Notice::success(__('Saved'));

        return redirect("/admin/forms/{$form->id}/edit");
    }

    public function update(Request $request, int $id)
    {
        $form = Form::findOrFail($id);
        $form->update($this->validated($request, $form));
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(int $id)
    {
        Form::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return redirect('/admin/forms');
    }

    public function entries(int $id)
    {
        $form = Form::findOrFail($id);
        $page = $form->entries()->latest('id')->paginate(25);
        $rows = collect($page->items())->map(fn (FormEntry $entry) => [
            'id' => $entry->id,
            'when' => $entry->created_at->translatedFormat('j M Y, H:i'),
            'unread' => $entry->read_at === null,
            'answers' => $entry->answers,
        ]);

        // Shown is read; this screen still marks which were new.
        $form->entries()->whereKey($rows->pluck('id'))->whereNull('read_at')->update(['read_at' => now()]);

        return Inertia::render('form-entries', [
            'form' => $form->only('id', 'name'),
            'entries' => $rows,
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ]);
    }

    public function deleteEntry(int $id, int $entry)
    {
        Form::findOrFail($id)->entries()->findOrFail($entry)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    /** Every entry as a spreadsheet file. */
    public function export(int $id)
    {
        $form = Form::findOrFail($id);

        return response()->streamDownload(function () use ($form) {
            $labels = [];
            $form->entries()->each(function (FormEntry $entry) use (&$labels) {
                foreach ($entry->answers as $answer) {
                    $labels[$answer['label']] = true;
                }
            });
            $labels = array_keys($labels);
            $out = fopen('php://output', 'w');
            // A spreadsheet runs a cell that starts like a formula, so those are made plain text.
            $safe = fn (string $cell) => preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
            $write = fn (array $row) => fputcsv($out, array_map($safe, $row), escape: '');

            fwrite($out, "\xEF\xBB\xBF");
            $write([__('When'), ...array_map(strval(...), $labels)]);
            $form->entries()->orderBy('id')->each(function (FormEntry $entry) use ($labels, $write) {
                $values = array_column($entry->answers, 'value', 'label');
                $write([$entry->created_at->toDateTimeString(), ...array_map(fn ($label) => (string) ($values[$label] ?? ''), $labels)]);
            });
        }, $form->slug.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function editor(Form $form)
    {
        return Inertia::render('form-editor', [
            'title' => $form->exists ? $form->name : __('New form'),
            'id' => $form->id,
            'record' => [
                'name' => $form->name ?? '', 'slug' => $form->slug ?? '', 'fields' => $form->fields,
                'button' => $form->button ?? '', 'thanks' => $form->thanks ?? '', 'notify' => $form->notify ?? [], 'open' => (bool) $form->open,
            ],
            'people' => $this->staff()->map->only('id', 'name')->values(),
        ]);
    }

    /** Those who may read entries, and so may be told of them. */
    private function staff()
    {
        return User::orderBy('name')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('content'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Form $form = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('forms')->ignore($form)],
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            'fields.*.key' => ['required', 'string', 'regex:/^[a-z0-9_]{1,40}$/', 'distinct'],
            'fields.*.label' => ['required', 'string', 'max:200'],
            'fields.*.type' => ['required', Rule::in(Form::TYPES)],
            'fields.*.required' => ['boolean'],
            'fields.*.options' => ['nullable', 'array', 'max:100'],
            'fields.*.options.*' => ['nullable', 'string', 'max:200'],
            'button' => ['nullable', 'string', 'max:100'],
            'thanks' => ['nullable', 'string', 'max:1000'],
            'notify' => ['present', 'array'],
            'notify.*' => [Rule::in($this->staff()->pluck('id'))],
            'open' => ['boolean'],
        ]);

        $data['fields'] = array_map(function (array $field) {
            $options = $field['type'] === 'select' ? array_values(array_unique(array_filter(array_map(fn ($option) => trim((string) $option), $field['options'] ?? []), 'strlen'))) : [];

            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages(['fields' => __('A list to choose from needs at least one choice: :name', ['name' => $field['label']])]);
            }

            return ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'required' => (bool) ($field['required'] ?? false), 'options' => $options];
        }, array_values($data['fields']));

        return $data;
    }
}
