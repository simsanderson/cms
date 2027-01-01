<?php

namespace App\Http\Controllers\Admin;

use App\Support\SafeAddress;
use App\Models\Form;
use App\Services\GroupJoin;
use App\Models\Group;
use App\Models\FormEntry;
use App\Models\User;
use App\Services\Languages;
use App\Services\FormActions;
use App\Services\PayPal;
use App\Services\Recurring;
use App\Support\Addresses;
use App\Support\Questions;
use App\Support\Uploads;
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
        return ['name' => __('Name'), 'entries' => __('Entries'), 'unread' => __('Unread'), 'open' => __('Open'), 'told' => __('Who is told')];
    }

    protected function cells(Model $form): array
    {
        return [
            'told' => User::whereIn('id', $form->notify ?? [])->orderBy('name')->pluck('name')->concat($form->automations['also'] ?? [])->implode(', ') ?: __('Nobody'),'name' => $form->name, 'entries' => $form->entries_count, 'unread' => $form->unread_count, 'open' => $form->open];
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
            // Only those who write pages have somewhere to paste it.
            auth()->user()->can('content') ? Act::copy(__('Copy code'), "[form:{$form->slug}]") : null,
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
        $form = Form::findOrFail($id);

        // Nothing may go on being taken with no record of it here.
        foreach ($form->entries()->whereIn('recurring', ['pending', 'active'])->get() as $entry) {
            if (! app(Recurring::class)->stop($entry)) {
                Notice::error(__('Not deleted'), __('PayPal could not be asked to stop a repeating payment. Try again later.'));

                return back();
            }
        }

        $form->delete();
        Notice::success(__('Deleted'));

        return redirect('/admin/forms');
    }

    public function entries(int $id)
    {
        $form = Form::findOrFail($id);
        $page = $form->entries()->latest('id')->paginate(25);
        $group = Gate::allows('users') ? Group::find($form->automations['group']['id'] ?? 0) : null;
        $known = $group ? User::whereIn('email', collect($page->items())->map(fn (FormEntry $entry) => GroupJoin::address($form, $entry))->filter())->with('groups')->get()->keyBy('email') : collect();
        // Where each sender stands with the group: not yet, invited, or in.
        $standing = function (FormEntry $entry) use ($form, $group, $known): ?string {
            if (! $group || ! ($email = GroupJoin::address($form, $entry))) {
                return null;
            }

            $user = $known->get($email);

            return $user?->groups->contains($group) ? ($user->pending === 'invite' ? 'invited' : 'in') : 'no';
        };
        $rows = collect($page->items())->map(fn (FormEntry $entry) => [
            'id' => $entry->id,
            'when' => $entry->created_at->translatedFormat('j M Y, H:i'),
            'unread' => $entry->read_at === null,
            'answers' => array_map(fn (array $answer) => Uploads::without([$answer])[0] + [
                'url' => isset($answer['file']) ? "/admin/forms/{$id}/entries/{$entry->id}/files/{$answer['key']}" : null,
            ], $entry->answers),
            'standing' => $standing($entry),
            'payment' => $entry->payment ? [
                'amount' => $entry->payment['amount'].' '.$entry->payment['currency'],
                'status' => $entry->payment['status'],
                'label' => $entry->paymentLabel(),
                'test' => ! $entry->payment['live'],
                'every' => $entry->every(),
                'stoppable' => in_array($entry->recurring, ['pending', 'active'], true),
            ] : null,
        ]);

        // Shown is read; this screen still marks which were new.
        $form->entries()->whereKey($rows->pluck('id'))->whereNull('read_at')->update(['read_at' => now()]);

        return Inertia::render('form-entries', [
            'form' => $form->only('id', 'name'),
            'code' => Act::copy(__('Copy code'), "[form:{$form->slug}]"),
            'group' => $group?->name,
            'entries' => $rows,
            'page' => $page->currentPage(),
            'lastPage' => $page->lastPage(),
        ]);
    }

    /** Lets this sender into the form's group, inviting them if they have no account. */
    public function join(int $id, int $entry, GroupJoin $join)
    {
        $form = Form::findOrFail($id);
        $group = Group::findOrFail($form->automations['group']['id'] ?? 0);
        [$did, $failed] = $join->approve($group, $form, $form->entries()->findOrFail($entry));

        if ($failed) {
            Notice::error(__('Done, but the message to them was not sent'), implode(', ', $failed));
        } else {
            Notice::success($did === 'invited' ? __('Invitation sent') : __('Added to :group', ['group' => $group->name]));
        }

        return back();
    }

    public function file(int $id, int $entry, string $key)
    {
        return Uploads::download(Form::findOrFail($id)->entries()->findOrFail($entry)->answers, $key);
    }

    public function deleteEntry(int $id, int $entry)
    {
        $entry = Form::findOrFail($id)->entries()->findOrFail($entry);

        if (! app(Recurring::class)->stop($entry)) {
            Notice::error(__('Not deleted'), __('PayPal could not be asked to stop a repeating payment. Try again later.'));

            return back();
        }

        $entry->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    /** Asks PayPal where a payment that is not finished now stands. */
    public function checkPayment(int $id, int $entry, PayPal $paypal)
    {
        $entry = Form::findOrFail($id)->entries()->whereNotNull('order_id')->findOrFail($entry);

        if ($entry->recurring !== null) {
            app(Recurring::class)->check($entry);
            Notice::success($entry->fresh()->paymentLabel());

            return back();
        }

        $wasSettled = in_array($entry->payment['status'] ?? null, ['paid', 'pending'], true);

        try {
            $settled = $entry->settle($paypal->order($entry->order_id));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('PayPal could not be asked'), $e->getMessage());

            return back();
        }

        Notice::success($settled ? $entry->paymentLabel() : __('No money has been taken for this one.'));

        // The money arrived but the answer was lost on the way: do now what would have been done then.
        if (! $wasSettled && in_array($entry->payment['status'] ?? null, ['paid', 'pending'], true)) {
            FormActions::after($entry->form()->firstOrFail(), $entry, $entry->payment['language'] ?? Languages::site());
        }

        return back();
    }

    public function stopPayment(int $id, int $entry, Recurring $recurring)
    {
        $entry = Form::findOrFail($id)->entries()->whereNotNull('recurring')->findOrFail($entry);

        $recurring->stop($entry)
            ? Notice::success(__('Stopped. No more will be taken.'))
            : Notice::error(__('PayPal could not be asked'), __('Try again later.'));

        return back();
    }

    /** Every entry as a spreadsheet file. */
    public function export(int $id)
    {
        $form = Form::findOrFail($id);

        return response()->streamDownload(function () use ($form) {
            // Two questions worded alike are two columns.
            $columns = function (array $answers): array {
                $seen = $out = [];

                foreach ($answers as $answer) {
                    $nth = $seen[$answer['label']] = ($seen[$answer['label']] ?? 0) + 1;
                    $out[$answer['label']."\0".$nth] = $answer['value'];
                }

                return $out;
            };
            $labels = [];
            $form->entries()->each(function (FormEntry $entry) use (&$labels, $columns) {
                $labels += array_fill_keys(array_keys($columns($entry->answers)), true);
            });
            $labels = array_keys($labels);
            $paid = $form->entries()->whereNotNull('payment')->exists();
            $out = fopen('php://output', 'w');
            // A spreadsheet runs a cell that starts like a formula, so those are made plain text.
            $safe = fn (string $cell) => preg_match('/^[=+\-@\t\r]/', $cell) ? "'".$cell : $cell;
            $write = fn (array $row) => fputcsv($out, array_map($safe, $row), escape: '');

            fwrite($out, "\xEF\xBB\xBF");
            $write([__('When'), ...array_map(fn ($label) => explode("\0", $label)[0], $labels), ...($paid ? [__('Amount'), __('Payment')] : [])]);
            $form->entries()->orderBy('id')->each(function (FormEntry $entry) use ($labels, $write, $paid, $columns) {
                $values = $columns($entry->answers);
                $money = $paid ? [$entry->payment ? $entry->payment['amount'].' '.$entry->payment['currency'] : '', (string) $entry->paymentLabel()] : [];
                $write([$entry->created_at->toDateTimeString(), ...array_map(fn ($label) => (string) ($values[$label] ?? ''), $labels), ...$money]);
            });
        }, $form->slug.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function editor(Form $form)
    {
        // Someone deleted or no longer staff would block saving, with no box to untick.
        $staff = $this->staff()->pluck('id')->all();

        return Inertia::render('form-editor', [
            'title' => $form->exists ? $form->name : __('New form'),
            'id' => $form->id,
            'record' => [
                'name' => $form->name ?? '', 'slug' => $form->slug ?? '', 'fields' => $form->fields,
                'button' => $form->button ?? '', 'thanks' => $form->thanks ?? '', 'notify' => array_values(array_intersect($form->notify ?? [], $staff)), 'open' => (bool) $form->open, 'members' => (bool) $form->members, 'drafts' => (bool) $form->drafts,
                'second' => ['on' => isset($form->automations['second'])] + ($form->automations['second'] ?? ['field' => '', 'subject' => '', 'message' => '']),
                'reply' => ['on' => isset($form->automations['reply'])] + ($form->automations['reply'] ?? ['field' => '', 'subject' => '', 'message' => '']),
                'group' => ['id' => (string) (Group::whereKey($form->automations['group']['id'] ?? 0)->value('id') ?? ''), 'field' => $form->automations['group']['field'] ?? ''],
                'routes' => array_values(array_filter($form->automations['routes'] ?? [], fn ($route) => empty($route['user']) || in_array($route['user'], $staff))),
                'also' => Gate::allows('users') ? implode("\n", $form->automations['also'] ?? []) : '',
                'webhook' => $form->automations['webhook']['url'] ?? '',
                'payment' => ['on' => (bool) $form->payment] + ($form->payment ?? ['type' => 'fixed', 'amount' => '', 'currency' => 'USD', 'description' => '']),
            ],
            // Where entries are sent, and who by answer, are for those who manage people.
            'manager' => Gate::allows('users'),
            'groups' => Gate::allows('users') ? Group::orderBy('name')->get(['id', 'name']) : [],
            'secret' => Gate::allows('users') ? ($form->automations['webhook']['secret'] ?? null) : null,
            'currencies' => PayPal::CURRENCIES,
            'paypalReady' => app(PayPal::class)->configured(),
            'people' => $this->staff()->map->only('id', 'name')->values(),
        ]);
    }

    /** Those who may read entries, and so may be told of them. */
    private function staff()
    {
        return User::orderBy('name')->get()->filter(fn (User $user) => Gate::forUser($user)->allows('forms'));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Form $form = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:100', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', Rule::unique('forms')->ignore($form)],
            'fields' => ['required', 'array', 'min:1', 'max:50'],
            ...Questions::editing(),
            'button' => ['nullable', 'string', 'max:100'],
            'thanks' => ['nullable', 'string', 'max:1000'],
            'notify' => ['present', 'array'],
            'notify.*' => [Rule::in($this->staff()->pluck('id'))],
            'open' => ['boolean'],
            'members' => ['boolean'],
            'drafts' => ['boolean'],
            'second.on' => ['boolean'],
            'second.field' => ['required_if_accepted:second.on', 'nullable', 'string'],
            'second.subject' => ['required_if_accepted:second.on', 'nullable', 'string', 'max:200'],
            'second.message' => ['required_if_accepted:second.on', 'nullable', 'string', 'max:5000'],
            'reply.on' => ['boolean'],
            'reply.field' => ['required_if_accepted:reply.on', 'nullable', 'string'],
            'reply.subject' => ['required_if_accepted:reply.on', 'nullable', 'string', 'max:200'],
            'reply.message' => ['required_if_accepted:reply.on', 'nullable', 'string', 'max:5000'],
            'group.id' => ['nullable', 'integer', 'exists:groups,id'],
            'group.field' => ['nullable', 'string'],
            'routes' => ['array', 'max:50'],
            'routes.*.field' => ['required', 'string'],
            'routes.*.match' => ['nullable', 'in:is,contains'],
            'routes.*.value' => ['required', 'string', 'max:200'],
            'routes.*.user' => ['nullable', 'required_without:routes.*.email', Rule::in($this->staff()->pluck('id'))],
            'routes.*.email' => ['nullable', 'required_without:routes.*.user', 'email', 'max:254'],
            'also' => ['nullable', 'string', 'max:2000'],
            'webhook' => ['nullable', 'url:https', 'max:500'],
            'payment.on' => ['boolean'],
            'payment.type' => ['required_if_accepted:payment.on', 'nullable', 'in:fixed,choose,count'],
            'payment.amount' => ['exclude_if:payment.type,count', 'required_if_accepted:payment.on', 'nullable', 'numeric', 'min:1', 'max:100000'],
            'payment.currency' => ['required_if_accepted:payment.on', 'nullable', Rule::in(PayPal::CURRENCIES)],
            'payment.description' => ['nullable', 'string', 'max:127'],
            'payment.later' => ['boolean'],
            'payment.every' => ['nullable', 'in:month,year,ask'],
        ]);

        $data['fields'] = Questions::clean($data['fields']);

        $kept = $form?->automations ?? [];
        $automations = array_intersect_key($kept, ['routes' => 1, 'webhook' => 1, 'also' => 1, 'group' => 1]);

        if ($data['reply']['on'] ?? false) {
            if (! collect($data['fields'])->contains(fn ($field) => $field['key'] === $data['reply']['field'] && $field['type'] === 'email')) {
                throw ValidationException::withMessages(['reply.field' => __('Choose the email question the answer goes to.')]);
            }

            $automations['reply'] = Arr::only($data['reply'], ['field', 'subject', 'message']);
        }

        if ($data['second']['on'] ?? false) {
            if (! collect($data['fields'])->contains(fn ($field) => $field['key'] === $data['second']['field'] && $field['type'] === 'email')) {
                throw ValidationException::withMessages(['second.field' => __('Choose the email question the answer goes to.')]);
            }

            $automations['second'] = Arr::only($data['second'], ['field', 'subject', 'message']);
        }

        if (Gate::allows('users')) {
            $automations['routes'] = array_values(array_map(fn ($route) => [
                'field' => $route['field'], 'match' => $route['match'] ?? 'is', 'value' => $route['value'],
                'user' => empty($route['user']) ? null : (int) $route['user'], 'email' => empty($route['user']) ? $route['email'] : null,
            ], $data['routes'] ?? []));
            unset($automations['webhook'], $automations['also'], $automations['group']);

            if ($group = $data['group']['id'] ?? null) {
                if (! collect($data['fields'])->contains(fn ($field) => $field['key'] === ($data['group']['field'] ?? null) && $field['type'] === 'email')) {
                    throw ValidationException::withMessages(['group.field' => __('Choose the email question that says who to add.')]);
                }

                $automations['group'] = ['id' => (int) $group, 'field' => $data['group']['field']];
            }

            if ($also = Addresses::parse($data['also'] ?? null, 'also')) {
                $automations['also'] = $also;
            }

            if ($url = $data['webhook'] ?? null) {
                if (SafeAddress::public((string) parse_url($url, PHP_URL_HOST)) === null) {
                    throw ValidationException::withMessages(['webhook' => __('That address cannot be reached from outside, so it is not allowed.')]);
                }

                $automations['webhook'] = ['url' => $url, 'secret' => $kept['webhook']['secret'] ?? Str::random(40)];
            }
        }

        $money = $data['payment'] ?? [];
        $data['payment'] = ($money['on'] ?? false) ? [
            'type' => $money['type'], 'currency' => $money['currency'], 'description' => $money['description'] ?? '',
            'amount' => PayPal::amount((float) ($money['amount'] ?? 0), $money['currency']),
            // What repeats is taken by PayPal from the start.
            'every' => $money['every'] ?? null, 'later' => ! empty($money['later']) && empty($money['every']),
        ] : null;
        $data['automations'] = $automations ?: null;

        $data['drafts'] = ($data['members'] ?? false) && ($data['drafts'] ?? false);

        return Arr::except($data, ['reply', 'second', 'routes', 'webhook', 'also']);
    }

    protected function about(): ?string
    {
        return __('Forms people fill in, what they sent, and who is told.');
    }
}
