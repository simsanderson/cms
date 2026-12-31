<?php

namespace App\Http\Controllers\Admin;

use App\Models\Course;
use App\Models\DiscountCode;
use App\Models\Product;
use App\Models\Program;
use App\Services\PayPal;
use App\Support\Act;
use App\Support\Field;
use App\Support\Money;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class DiscountsController extends ListController
{
    protected array $searchable = ['code'];

    protected array $sortable = ['code', 'ends'];

    protected string $defaultSort = 'code';

    protected function title(): string
    {
        return __('Discount codes');
    }

    protected function query(Request $request): Builder
    {
        return DiscountCode::query();
    }

    protected function columns(): array
    {
        return ['code' => __('Code'), 'off' => __('Money off'), 'used' => __('Used'), 'ends' => __('Last day'), 'active' => __('On')];
    }

    protected function cells(Model $code): array
    {
        return [
            'code' => $code->code,
            'off' => implode(' + ', array_filter([$code->percent !== null ? ($code->percent + 0).'%' : ($code->amount !== null ? Money::show((int) $code->amount) : null), $code->free_shipping ? __('Free shipping') : null, $code->payments ? __(':count monthly payments', ['count' => $code->payments]) : null])),
            'used' => $code->most_uses === null ? (string) $code->uses : $code->uses.' / '.$code->most_uses,
            'ends' => $code->ends?->translatedFormat('j M Y'),
            'active' => $code->active,
        ];
    }

    /** @return array<int, array<string, mixed>> */
    private function fields(): array
    {
        return array_values(array_filter([
            Field::make('code', __('Code'), help: __('Letters, numbers and dashes. Buyers may type it in any case.')),
            Field::make('percent', __('Percent off'), help: __('Fill this or the amount, not both.')),
            Field::make('amount', __('Amount off (:currency)', ['currency' => Money::currency()])),
            Field::make('free_shipping', __('Free shipping'), 'toggle', help: __('Sending costs nothing. It may be used alone or with money off.')),
            Field::make('payments', __('Monthly payments with this code'), 'number', help: __('For a program with a payment plan: this many payments of the usual amount, instead of the usual number. Empty leaves the plan as it is.')),
            Field::make('minimum', __('Only for orders of at least')),
            Field::make('most_uses', __('How many times it can be used'), 'number', help: __('Leave empty for no limit.')),
            Field::make('ends', __('Last day'), 'date'),
            Field::make('products', __('Only these products'), 'multiselect', Product::orderBy('title')->pluck('title', 'id')->all(), help: __('With nothing chosen here or below, the code is good on everything.')),
            Field::make('courses', __('Only these courses'), 'multiselect', Course::orderBy('title')->pluck('title', 'id')->all()),
            Field::make('programs', __('Only these programs'), 'multiselect', Program::orderBy('title')->pluck('title', 'id')->all()),
            \App\Services\Academy::on() ? Field::make('tuition', __('Good on tuition'), 'toggle', help: __('Students type it under My tuition, and it comes off that term’s tuition. With no products, courses or programs chosen, it is good on tuition alone.')) : null,
            Field::make('active', __('On'), 'toggle'),
        ]));
    }

    /** @return array<string, mixed> */
    private function values(?DiscountCode $code): array
    {
        return [
            'code' => $code?->code ?? '', 'percent' => $code?->percent === null ? '' : (string) ($code->percent + 0),
            'amount' => Money::typed($code?->amount), 'minimum' => Money::typed($code?->minimum), 'most_uses' => (string) ($code?->most_uses ?? ''),
            'ends' => $code?->ends?->toDateString() ?? '', 'products' => array_map(strval(...), $code?->products ?? []),
            'courses' => array_map(strval(...), $code?->courses ?? []), 'programs' => array_map(strval(...), $code?->programs ?? []), 'active' => $code?->active ?? true, 'free_shipping' => $code?->free_shipping ?? false, 'payments' => (string) ($code?->payments ?? ''),
            'tuition' => $code?->tuition ?? false,
        ];
    }

    protected function headerActions(): array
    {
        return [Act::form(__('New code'), '/admin/discounts', $this->fields(), $this->values(null))];
    }

    protected function actions(Model $code): array
    {
        return [
            Act::form(__('Edit'), "/admin/discounts/{$code->id}", $this->fields(), $this->values($code), 'put', heading: __('Edit :name', ['name' => $code->code])),
            Act::delete("/admin/discounts/{$code->id}", __('Delete :name?', ['name' => $code->code])),
        ];
    }

    public function store(Request $request)
    {
        return $this->keep(new DiscountCode, $request);
    }

    public function update(Request $request, int $id)
    {
        return $this->keep(DiscountCode::findOrFail($id), $request);
    }

    public function destroy(int $id)
    {
        DiscountCode::findOrFail($id)->delete();
        Notice::success(__('Deleted'));

        return back();
    }

    private function keep(DiscountCode $code, Request $request)
    {
        $request->merge(['code' => mb_strtoupper(trim((string) $request->input('code')))]);
        $money = ['nullable', 'numeric', 'min:0.01', 'max:1000000', 'decimal:0,'.PayPal::decimals(Money::currency())];
        $data = $request->validate([
            'code' => ['required', 'string', 'max:40', 'regex:/^[A-Z0-9-]+$/', Rule::unique('discount_codes')->ignore($code->id)],
            'percent' => ['nullable', 'numeric', 'min:0.01', 'max:100'],
            'amount' => $money, 'minimum' => $money,
            'most_uses' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'ends' => ['nullable', 'date_format:Y-m-d'],
            'products' => ['array'], 'products.*' => ['integer', 'exists:products,id'],
            'courses' => ['array'], 'courses.*' => ['integer', 'exists:courses,id'],
            'programs' => ['array'], 'programs.*' => ['integer', 'exists:programs,id'],
            'active' => ['boolean'], 'free_shipping' => ['boolean'], 'payments' => ['nullable', 'integer', 'min:2', 'max:60'], 'tuition' => ['boolean'],
        ]);

        $free = (bool) ($data['free_shipping'] ?? false);
        $both = filled($data['percent'] ?? null) && filled($data['amount'] ?? null);

        if ($both || (! $free && blank($data['percent'] ?? null) && blank($data['amount'] ?? null) && blank($data['payments'] ?? null))) {
            throw ValidationException::withMessages(['percent' => __('Give either a percent or an amount.')]);
        }

        $kept = fn (string $name) => filled($data[$name] ?? null) ? Money::keep($data[$name]) : null;

        $code->fill([
            'code' => $data['code'], 'percent' => $data['percent'] ?? null, 'amount' => $kept('amount'), 'minimum' => $kept('minimum'),
            'free_shipping' => $free, 'payments' => $data['payments'] ?? null, 'most_uses' => $data['most_uses'] ?? null, 'ends' => $data['ends'] ?? null, 'active' => (bool) ($data['active'] ?? false),
            'products' => array_map(intval(...), $data['products'] ?? []) ?: null,
            'tuition' => (bool) ($data['tuition'] ?? $code->tuition),
            'courses' => array_map(intval(...), $data['courses'] ?? []) ?: null,
            'programs' => array_map(intval(...), $data['programs'] ?? []) ?: null,
        ])->save();

        Notice::success(__('Saved'));

        return back();
    }

    protected function about(): ?string
    {
        return __('Codes that take money off at checkout.');
    }
}
