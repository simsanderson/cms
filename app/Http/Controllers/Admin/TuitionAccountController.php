<?php

namespace App\Http\Controllers\Admin;

use App\Models\Term;
use App\Models\TuitionEntry;
use App\Models\User;
use App\Services\Tuition;
use App\Support\Act;
use App\Support\Field;
use App\Support\Money;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** One student's account, where staff add charges, credits and money handed in. */
class TuitionAccountController extends ListController
{
    protected array $sortable = ['created_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    private function student(): User
    {
        return User::findOrFail((int) request()->route('user'));
    }

    protected function title(): string
    {
        return __('Account of :name', ['name' => $this->student()->name]);
    }

    protected function about(): ?string
    {
        $id = $this->student()->id;
        $coming = Tuition::scheduled($id);

        return __('Owed: :amount', ['amount' => Money::show(Tuition::balance($id))])
            .($coming ? ' · '.__(':amount of it is to come by set payments', ['amount' => Money::show($coming)]) : '');
    }

    protected function query(Request $request): Builder
    {
        return TuitionEntry::query()->with('term')->where('user_id', $this->student()->id);
    }

    protected function columns(): array
    {
        return ['created_at' => __('Date'), 'description' => __('What'), 'term' => __('Term'), 'kind' => __('Kind'), 'amount' => __('Amount')];
    }

    protected function cells(Model $one): array
    {
        return [
            'created_at' => $one->created_at->translatedFormat('j M Y'),
            'description' => $one->description.($one->method ? ' · '.(TuitionEntry::methods()[$one->method] ?? $one->method) : ''),
            'term' => $one->term?->name, 'kind' => $one->kindLabel(), 'amount' => Money::show($one->amount),
        ];
    }

    protected function actions(Model $one): array
    {
        // What PayPal brought is not for removing.
        return [str_starts_with((string) $one->source, 'order:') ? null
            : Act::delete("/admin/academy/tuition/{$one->user_id}/{$one->id}", __('Remove this line from the account?'), __('Remove'))];
    }

    protected function headerActions(): array
    {
        $id = $this->student()->id;

        return [
            Act::go(__('All students'), '/admin/academy/tuition'),
            Act::form(__('Add a line'), "/admin/academy/tuition/{$id}", [
                Field::make('kind', __('Kind'), 'select', ['payment' => __('Payment'), 'charge' => __('Charge'), 'credit' => __('Credit')],
                    __('A credit is a scholarship, a waiver or a correction.')),
                Field::make('amount', __('Amount')),
                Field::make('description', __('What'), help: __('Such as Room fee, or Scholarship. A payment needs none.')),
                Field::make('method', __('Paid by'), 'select', TuitionEntry::methods(), __('For a payment.')),
                Field::make('term_id', __('Term'), 'select', ['' => __('None')] + Term::orderByDesc('starts_on')->pluck('name', 'id')->all()),
            ], ['kind' => 'payment', 'amount' => '', 'description' => '', 'method' => 'check', 'term_id' => '']),
        ];
    }

    public function add(Request $request, int $user)
    {
        $student = User::findOrFail($user);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['charge', 'credit', 'payment'])],
            'amount' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            'description' => ['nullable', 'required_unless:kind,payment', 'string', 'max:200'],
            'method' => ['nullable', Rule::in(array_keys(TuitionEntry::methods()))],
            'term_id' => ['nullable', 'exists:academy_terms,id'],
        ], [], ['amount' => __('Amount'), 'description' => __('What')]);
        $payment = $data['kind'] === 'payment';
        $amount = Money::keep($data['amount']);

        TuitionEntry::create([
            'user_id' => $student->id, 'term_id' => $data['term_id'] ?? null, 'kind' => $data['kind'],
            'description' => ($data['description'] ?? null) ?: __('Payment received'),
            'amount' => $data['kind'] === 'charge' ? $amount : -$amount,
            'method' => $payment ? ($data['method'] ?? 'other') : null, 'by_id' => $request->user()->id,
        ]);
        Notice::success(__('Saved'));

        return back();
    }

    public function remove(int $user, int $entry)
    {
        TuitionEntry::where('user_id', $user)->where(fn ($query) => $query->whereNull('source')->orWhere('source', 'not like', 'order:%'))->findOrFail($entry)->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
