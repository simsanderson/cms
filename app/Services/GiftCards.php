<?php

namespace App\Services;

use App\Models\GiftCard;
use App\Models\Order;

/** Makes the cards bought, and takes and gives back what is spent from one. */
class GiftCards
{
    /** One card for each bought, once the money is in. */
    public function issue(Order $order): void
    {
        $bought = $order->items()->where('kind', 'giftcard')->get();

        if ($bought->isEmpty() || GiftCard::where('order_id', $order->id)->exists()) {
            return;
        }

        foreach ($bought as $item) {
            for ($i = 0; $i < $item->quantity; $i++) {
                GiftCard::create(['code' => GiftCard::newCode(), 'amount' => $item->price, 'balance' => $item->price, 'currency' => $order->currency, 'order_id' => $order->id, 'email' => $order->email]);
            }
        }
    }

    /** Sets aside what an order is to have from its card. False when the card no longer holds that much. */
    public function take(Order $order): bool
    {
        if (! $order->gift_amount || $order->gift_taken) {
            return true;
        }

        // One statement, so two buyers cannot both spend the last of it.
        $taken = GiftCard::where('code', $order->gift_code)->where('currency', $order->currency)->where('void', false)
            ->where('balance', '>=', $order->gift_amount)->decrement('balance', $order->gift_amount);

        if (! $taken) {
            return false;
        }

        $order->forceFill(['gift_taken' => true])->saveQuietly();

        return true;
    }

    public function giveBack(Order $order): void
    {
        // Claimed first, so it is given back once however many ask.
        if (Order::whereKey($order->id)->where('gift_taken', true)->update(['gift_taken' => false])) {
            GiftCard::where('code', $order->gift_code)->increment('balance', $order->gift_amount);
            $order->gift_taken = false;
        }
    }

    /** A cancelled order: what it bought is worth nothing now, and what it spent goes back. */
    public function cancelled(Order $order): void
    {
        GiftCard::where('order_id', $order->id)->update(['void' => true]);
        $this->giveBack($order);
    }
}
