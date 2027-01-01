<?php

namespace App\Services;

use App\Models\SavedCart;
use App\Models\Setting;

/** One message, once, to someone who left things in their cart a day ago. Off until switched on. */
class CartReminders
{
    public function __construct(private Notifier $notifier) {}

    public static function on(): bool
    {
        return (bool) (Setting::group('reminders')['cart'] ?? false);
    }

    public function send(): void
    {
        if (! self::on() || CopyMode::on()) {
            return;
        }

        SavedCart::with('user')->whereNull('reminded_at')->whereBetween('changed_at', [now()->subDays(14), now()->subDay()])->limit(10)->get()
            ->each(function (SavedCart $cart) {
                // Marked first, so two visits at once cannot both send it.
                if (! SavedCart::whereKey($cart->id)->whereNull('reminded_at')->update(['reminded_at' => now()]) || $cart->user->pending) {
                    return;
                }

                $this->notifier->send([$cart->user], fn () => __('You left something in your cart'),
                    fn () => __('What you picked out at :site is still in your cart. Nothing has been charged.', ['site' => config('app.name')]),
                    url('/cart'), kind: 'cart');
            });
    }
}
