<?php

namespace App\Http\Controllers\Admin;

use App\Models\Term;
use App\Models\TuitionDiscount;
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
use Illuminate\Validation\ValidationException;

/** One student's account, where staff add charges, credits and money handed in. */
class TuitionAccountController extends ListController
{
    public const NO_DISCOUNT = ['percent' => '', 'amount' => '', 'reason' => '', 'term_id' => ''];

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
            .($coming ? ' · '.__(':amount of it is to come by set payments', ['amount' => Money::show($coming)]) : '')
            .TuitionDiscount::with('term')->where('user_id', $id)->get()->map(fn (TuitionDiscount $one) => ' · '.__('Discount: :reason', ['reason' => $one->label()]))->implode('');
    }

    /** @return list<array<string, mixed>> */
    public static function discountFields(): array
    {
        return [
            Field::make('percent', __('Percent off'), help: __('Fill this or the amount, not both.')),
            Field::make('amount', __('Amount off (:currency)', ['currency' => Money::currency()]), help: __('Off each term it is for.')),
            Field::make('reason', __('Reason'), help: __('Such as Missionary family. The student sees it.')),
            Field::make('term_id', __('Term'), 'select', ['' => __('Every term')] + Term::current()->orderBy('starts_on')->pluck('name', 'id')->all()),
        ];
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
        // What PayPal brought is not for removing, and a discount is ended as a whole, above.
        return [preg_match('/^(order|discount):/', (string) $one->source) ? null
            : Act::delete("/admin/academy/tuition/{$one->user_id}/{$one->id}", __('Remove this line from the account?'), __('Remove'))];
    }

    protected function headerActions(): array
    {
        $id = $this->student()->id;

        return [
            Act::go(__('All students'), '/admin/academy/tuition'),
            ...TuitionDiscount::with('term')->where('user_id', $id)->get()->map(fn (TuitionDiscount $one) => Act::delete(
                "/admin/academy/tuition/{$id}/discount/{$one->id}", __('End the discount :discount? Terms already over keep what they were given.', ['discount' => $one->label()]),
                __('End :reason', ['reason' => $one->reason]),
            ))->all(),
            Act::form(__('Give a discount'), "/admin/academy/tuition/{$id}/discount", self::discountFields(), self::NO_DISCOUNT),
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

    public function discount(Request $request, int $user, Tuition $tuition)
    {
        $student = User::findOrFail($user);
        $data = $request->validate([
            'percent' => ['nullable', 'numeric', 'gt:0', 'max:100'],
            'amount' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'reason' => ['required', 'string', 'max:150'],
            'term_id' => ['nullable', 'exists:academy_terms,id'],
        ], [], ['percent' => __('Percent off'), 'amount' => __('Amount'), 'reason' => __('Reason')]);

        if (filled($data['percent'] ?? null) === filled($data['amount'] ?? null)) {
            throw ValidationException::withMessages(['percent' => __('Give either a percent or an amount.')]);
        }

        TuitionDiscount::create([
            'user_id' => $student->id, 'term_id' => $data['term_id'] ?? null, 'percent' => $data['percent'] ?? null,
            'amount' => filled($data['amount'] ?? null) ? Money::keep($data['amount']) : null, 'reason' => $data['reason'], 'by_id' => $request->user()->id,
        ]);
        $tuition->refresh($student->id);
        Notice::success(__('Saved'));

        return back();
    }

    public function endDiscount(int $user, int $discount, Tuition $tuition)
    {
        $tuition->end(TuitionDiscount::where('user_id', $user)->findOrFail($discount));
        Notice::success(__('Deleted'));

        return back();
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
        TuitionEntry::where('user_id', $user)->where(fn ($query) => $query->whereNull('source')->orWhere(fn ($query) => $query->where('source', 'not like', 'order:%')->where('source', 'not like', 'discount:%')))->findOrFail($entry)->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
