<?php

namespace App\Http\Controllers\Admin;

use App\Models\GiftCard;
use App\Support\Act;
use App\Support\Field;
use App\Support\Money;
use App\Support\Notice;
use App\Services\PayPal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/** The gift cards there are and what is left on each. */
class GiftCardsController extends ListController
{
    protected array $searchable = ['code', 'email'];

    protected array $sortable = ['created_at'];

    protected string $defaultSort = 'created_at';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Gift cards');
    }

    protected function about(): ?string
    {
        return __('Sold as a product of the kind “A gift card”, or given by hand here. The code is typed on the order when paying.');
    }

    protected function query(Request $request): Builder
    {
        return GiftCard::query()->with('order');
    }

    protected function columns(): array
    {
        return ['code' => __('Code'), 'email' => __('Email'), 'amount' => __('Amount'), 'balance' => __('Left'), 'order' => __('Order'), 'created_at' => __('Date'), 'active' => __('On')];
    }

    protected function cells(Model $card): array
    {
        return [
            'code' => $card->code, 'email' => $card->email, 'amount' => Money::show($card->amount, $card->currency), 'balance' => Money::show($card->balance, $card->currency),
            'order' => $card->order?->number(), 'created_at' => $card->created_at->translatedFormat('j M Y'), 'active' => ! $card->void,
        ];
    }

    protected function headerActions(): array
    {
        return [Act::form(__('New gift card'), '/admin/gift-cards', [
            Field::make('amount', __('Amount (:currency)', ['currency' => Money::currency()])),
            Field::make('email', __('Email'), 'email', help: __('Who it is for. Nothing is sent; give them the code.')),
        ], ['amount' => '', 'email' => ''])];
    }

    protected function actions(Model $card): array
    {
        return [
            Act::copy(__('Copy code'), $card->code),
            $card->void ? Act::send(__('Turn on'), "/admin/gift-cards/{$card->id}")
                : Act::send(__('Turn off'), "/admin/gift-cards/{$card->id}", 'post', __('Stop this card from being used?'), true),
        ];
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:100000', 'decimal:0,'.PayPal::decimals(Money::currency())],
            'email' => ['nullable', 'email', 'max:255'],
        ]);
        $amount = Money::keep($data['amount']);
        GiftCard::create(['code' => GiftCard::newCode(), 'amount' => $amount, 'balance' => $amount, 'currency' => Money::currency(), 'email' => $data['email'] ?? null]);
        Notice::success(__('Saved'));

        return back();
    }

    public function turn(int $id)
    {
        $card = GiftCard::findOrFail($id);
        $card->update(['void' => ! $card->void]);
        Notice::success(__('Saved'));

        return back();
    }
}
