<?php

namespace App\Http\Controllers\Admin;

use App\Models\Form;
use App\Models\FormEntry;
use App\Models\User;
use App\Services\FormActions;
use App\Services\PayPal;
use App\Support\Addresses;
use App\Support\Act;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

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
            'automations' => null,
            'payment' => null,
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
            'payment' => $entry->payment ? [
                'amount' => $entry->payment['amount'].' '.$entry->payment['currency'],
                'status' => $entry->payment['status'],
                'label' => $entry->paymentLabel(),
                'test' => ! $entry->payment['live'],
            ] : null,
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

    /** Asks PayPal where a payment that is not finished now stands. */
    public function checkPayment(int $id, int $entry, PayPal $paypal)
    {
        $entry = Form::findOrFail($id)->entries()->whereNotNull('order_id')->findOrFail($entry);

        try {
            $settled = $entry->settle($paypal->order($entry->order_id));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('PayPal could not be asked'), $e->getMessage());

            return back();
        }

        Notice::success($settled ? $entry->paymentLabel() : __('No money has been taken for this one.'));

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
            $paid = $form->entries()->whereNotNull('payment')->exists();
            $out = fopen('php://output', 'w');
            // A spreadsheet runs a cell that starts like a formula, so those are made plain text.
            $safe = fn (string $cell) => preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
            $write = fn (array $row) => fputcsv($out, array_map($safe, $row), escape: '');

            fwrite($out, "\xEF\xBB\xBF");
            $write([__('When'), ...array_map(strval(...), $labels), ...($paid ? [__('Amount'), __('Payment')] : [])]);
            $form->entries()->orderBy('id')->each(function (FormEntry $entry) use ($labels, $write, $paid) {
                $values = array_column($entry->answers, 'value', 'label');
                $money = $paid ? [$entry->payment ? $entry->payment['amount'].' '.$entry->payment['currency'] : '', (string) $entry->paymentLabel()] : [];
                $write([$entry->created_at->toDateTimeString(), ...array_map(fn ($label) => (string) ($values[$label] ?? ''), $labels), ...$money]);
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
                'reply' => ['on' => isset($form->automations['reply'])] + ($form->automations['reply'] ?? ['field' => '', 'subject' => '', 'message' => '']),
                'routes' => $form->automations['routes'] ?? [],
                'also' => Gate::allows('users') ? implode("\n", $form->automations['also'] ?? []) : '',
                'webhook' => $form->automations['webhook']['url'] ?? '',
                'payment' => ['on' => (bool) $form->payment] + ($form->payment ?? ['type' => 'fixed', 'amount' => '', 'currency' => 'USD', 'description' => '']),
            ],
            // Where entries are sent, and who by answer, are for those who manage people.
            'manager' => Gate::allows('users'),
            'secret' => Gate::allows('users') ? ($form->automations['webhook']['secret'] ?? null) : null,
            'currencies' => PayPal::CURRENCIES,
            'paypalReady' => app(PayPal::class)->configured(),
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
            'reply.on' => ['boolean'],
            'reply.field' => ['required_if_accepted:reply.on', 'nullable', 'string'],
            'reply.subject' => ['required_if_accepted:reply.on', 'nullable', 'string', 'max:200'],
            'reply.message' => ['required_if_accepted:reply.on', 'nullable', 'string', 'max:5000'],
            'routes' => ['array', 'max:50'],
            'routes.*.field' => ['required', 'string'],
            'routes.*.match' => ['nullable', 'in:is,contains'],
            'routes.*.value' => ['required', 'string', 'max:200'],
            'routes.*.user' => ['nullable', 'required_without:routes.*.email', Rule::in($this->staff()->pluck('id'))],
            'routes.*.email' => ['nullable', 'required_without:routes.*.user', 'email', 'max:254'],
            'also' => ['nullable', 'string', 'max:2000'],
            'webhook' => ['nullable', 'url:https', 'max:500'],
            'payment.on' => ['boolean'],
            'payment.type' => ['required_if_accepted:payment.on', 'nullable', 'in:fixed,choose'],
            'payment.amount' => ['required_if_accepted:payment.on', 'nullable', 'numeric', 'min:1', 'max:100000'],
            'payment.currency' => ['required_if_accepted:payment.on', 'nullable', Rule::in(PayPal::CURRENCIES)],
            'payment.description' => ['nullable', 'string', 'max:127'],
        ]);

        $data['fields'] = array_map(function (array $field) {
            $options = $field['type'] === 'select' ? array_values(array_unique(array_filter(array_map(fn ($option) => trim((string) $option), $field['options'] ?? []), 'strlen'))) : [];

            if ($field['type'] === 'select' && $options === []) {
                throw ValidationException::withMessages(['fields' => __('A list to choose from needs at least one choice: :name', ['name' => $field['label']])]);
            }

            return ['key' => $field['key'], 'label' => $field['label'], 'type' => $field['type'], 'required' => (bool) ($field['required'] ?? false), 'options' => $options];
        }, array_values($data['fields']));

        $kept = $form?->automations ?? [];
        $automations = array_intersect_key($kept, ['routes' => 1, 'webhook' => 1, 'also' => 1]);

        if ($data['reply']['on'] ?? false) {
            if (! collect($data['fields'])->contains(fn ($field) => $field['key'] === $data['reply']['field'] && $field['type'] === 'email')) {
                throw ValidationException::withMessages(['reply.field' => __('Choose the email question the answer goes to.')]);
            }

            $automations['reply'] = Arr::only($data['reply'], ['field', 'subject', 'message']);
        }

        if (Gate::allows('users')) {
            $automations['routes'] = array_values(array_map(fn ($route) => [
                'field' => $route['field'], 'match' => $route['match'] ?? 'is', 'value' => $route['value'],
                'user' => empty($route['user']) ? null : (int) $route['user'], 'email' => empty($route['user']) ? $route['email'] : null,
            ], $data['routes'] ?? []));
            unset($automations['webhook'], $automations['also']);

            if ($also = Addresses::parse($data['also'] ?? null, 'also')) {
                $automations['also'] = $also;
            }

            if ($url = $data['webhook'] ?? null) {
                if (FormActions::publicAddress((string) parse_url($url, PHP_URL_HOST)) === null) {
                    throw ValidationException::withMessages(['webhook' => __('That address cannot be reached from outside, so it is not allowed.')]);
                }

                $automations['webhook'] = ['url' => $url, 'secret' => $kept['webhook']['secret'] ?? Str::random(40)];
            }
        }

        $money = $data['payment'] ?? [];
        $data['payment'] = ($money['on'] ?? false) ? [
            'type' => $money['type'], 'currency' => $money['currency'], 'description' => $money['description'] ?? '',
            'amount' => PayPal::amount((float) $money['amount'], $money['currency']),
        ] : null;
        $data['automations'] = $automations ?: null;

        return Arr::except($data, ['reply', 'routes', 'webhook', 'also']);
    }
}
