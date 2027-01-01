<?php

namespace App\Services;

use App\Mail\SiteNotice;
use App\Models\Course;
use App\Models\DiscountCode;
use App\Models\MemberLevel;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Program;
use App\Models\Setting;
use App\Models\User;
use App\Support\Audience;
use App\Support\Money;
use App\Support\Own;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/** Stock and telling people, for orders. */
class Orders
{
    /** Whether what is in it is still for sale to this person, at the price written on it. */
    public function stillOffered(Order $order, ?User $user): bool
    {
        $audience = new Audience($user);

        foreach ($order->items as $item) {
            // No more than is owed, by the one who owes it.
            if ($item->kind === 'tuition') {
                if (! $user || $user->id !== $order->user_id || $order->total > Tuition::due($user->id) || $order->currency !== Money::currency()) {
                    return false;
                }

                continue;
            }

            if (in_array($item->kind, ['course', 'program', 'membership'], true)) {
                $what = match ($item->kind) {
                    'course' => Course::find($item->course_id),
                    'program' => Program::find($item->program_id),
                    default => MemberLevel::find($item->member_level_id),
                };

                if (! $what || ! $user || $user->id !== $order->user_id || ! app(Enrollment::class)->offered($what, $user) || $what->price !== $item->price || $order->currency !== Money::currency()) {
                    return false;
                }

                continue;
            }

            $product = $item->product_id ? Product::with('variants')->find($item->product_id) : null;

            if (! $product || ! $product->published || ! $audience->allows($product->audience) || $order->currency !== Money::currency()) {
                return false;
            }

            $choice = $item->variant_id ? $product->variants->firstWhere('id', $item->variant_id) : null;

            if (($item->variant_id && ! $choice) || (! $item->variant_id && $product->variants->isNotEmpty()) || ($choice?->price ?? $product->price) !== $item->price) {
                return false;
            }
        }

        return $this->codeStillGood($order);
    }

    /** The code gives the same money off now as when the order was made. */
    private function codeStillGood(Order $order): bool
    {
        if (! $order->code) {
            return true;
        }

        $code = DiscountCode::named($order->code);
        $lines = $order->items->map->line()->values()->all();

        return $code !== null && array_sum($code->off($lines)) === $order->discount;
    }

    /** Sets aside what was ordered. False, and nothing taken, when there is not enough. */
    public function takeStock(Order $order): bool
    {
        if ($order->stock_taken) {
            return true;
        }

        try {
            DB::transaction(function () use ($order) {
                foreach ($order->items as $item) {
                    $row = $this->stockRow($item);

                    if (! $row || (clone $row)->value('stock') === null) {
                        continue;
                    }

                    // One statement, so two buyers cannot both have the last one.
                    if (! (clone $row)->where('stock', '>=', $item->quantity)->decrement('stock', $item->quantity)) {
                        throw new \UnderflowException;
                    }
                }

                // A use of the code is set aside with the goods, so the last use goes to one buyer.
                if ($order->code) {
                    $used = DiscountCode::where('code', $order->code)->where(fn ($query) => $query->whereNull('most_uses')->orWhereColumn('uses', '<', 'most_uses'))->increment('uses');

                    if (! $used) {
                        throw new \UnderflowException;
                    }
                }

                if (! app(GiftCards::class)->take($order)) {
                    throw new \UnderflowException;
                }

                $order->update(['stock_taken' => true]);
            });
            $this->warnLowStock($order);
        } catch (\UnderflowException) {
            $order->stock_taken = false;
            $order->gift_taken = false;

            return false;
        }

        return true;
    }

    /** Told once, as what is left drops to the number the site chose. */
    private function warnLowStock(Order $order): void
    {
        $low = (int) (\App\Models\Setting::group('reminders')['low_stock'] ?? 0);

        if ($low < 1) {
            return;
        }

        rescue(function () use ($order, $low) {
            foreach ($order->items as $item) {
                $left = ($row = $this->stockRow($item)) ? (clone $row)->value('stock') : null;

                if ($left !== null && $left <= $low && $left + $item->quantity > $low) {
                    $staff = \App\Models\User::all()->filter(fn ($user) => \Illuminate\Support\Facades\Gate::forUser($user)->allows('store'));
                    app(Notifier::class)->send($staff, fn () => __('Running low: :name', ['name' => $item->title]),
                        fn () => __(':count left of :name.', ['count' => (int) $left, 'name' => $item->title]), url('/admin/products'), kind: 'order');
                }
            }
        });
    }

    public function giveStockBack(Order $order): void
    {
        if (! $order->stock_taken) {
            return;
        }

        DB::transaction(function () use ($order) {
            foreach ($order->items as $item) {
                $this->stockRow($item)?->whereNotNull('stock')->increment('stock', $item->quantity);
            }

            if ($order->code) {
                DiscountCode::where('code', $order->code)->where('uses', '>', 0)->decrement('uses');
            }

            app(GiftCards::class)->giveBack($order);
            $order->update(['stock_taken' => false]);
        });
    }

    private function stockRow($item)
    {
        return match (true) {
            $item->variant_id !== null => ProductVariant::whereKey($item->variant_id),
            $item->product_id !== null => Product::whereKey($item->product_id),
            default => null,
        };
    }

    /** After a payment: the buyer gets their receipt and staff hear of the order. */
    public function paid(Order $order): void
    {
        $this->afterwards(function () use ($order) {
            $this->tellBuyer($order, fn () => __('Your order :number', ['number' => $order->number()]),
                fn () => ($order->status === 'held' ? __('PayPal is holding your payment. We will write again when it clears.') : __('Thank you. We have your payment.'))."\n\n".$this->lines($order));
            $this->tellStaff($order);
        });
    }

    public function sent(Order $order): void
    {
        $this->afterwards(fn () => $this->tellBuyer($order, fn () => __('Your order :number is on its way', ['number' => $order->number()]),
            fn () => ($order->tracking ? __('Tracking: :tracking', ['tracking' => $order->tracking])."\n\n" : '').$this->lines($order)));
    }

    /** A new number, or a corrected one, for an order already on its way. */
    public function tracked(Order $order): void
    {
        $this->afterwards(fn () => $this->tellBuyer($order, fn () => __('Tracking number for your order :number', ['number' => $order->number()]),
            fn () => __('Tracking: :tracking', ['tracking' => $order->tracking])));
    }

    /** Part of the money went back in PayPal: what to do about it is for staff. */
    public function partReturned(Order $order): void
    {
        $this->afterwards(fn () => $this->tellStaff($order, fn () => __('Part of order :number was refunded in PayPal', ['number' => $order->number()])));
    }

    /** Told to the buyer when money is sent back and the order stands. */
    public function refunded(Order $order, int $amount): void
    {
        $this->afterwards(fn () => $this->tellBuyer($order, fn () => __('Money from your order :number was sent back', ['number' => $order->number()]),
            fn () => __(':amount is on its way back to you through PayPal.', ['amount' => $order->money($amount)])));
    }

    /** Only where money had moved, or might have: an order never paid is just tidied away. */
    public function cancelled(Order $order): void
    {
        $this->afterwards(function () use ($order) {
            $this->tellBuyer($order, fn () => __('Your order :number was cancelled', ['number' => $order->number()]),
                fn () => __('If you paid and have not had your money back, please write to us.')."\n\n".$this->lines($order));
            $this->tellStaff($order, fn () => __('Order :number was cancelled', ['number' => $order->number()]));
        });
    }

    /** After the answer has gone, so a slow mail server keeps no one waiting. */
    private function afterwards(\Closure $tell): void
    {
        $run = function () use ($tell) {
            $before = app()->getLocale();

            try {
                $tell();
            } catch (\Throwable $e) {
                report($e);
            } finally {
                app()->setLocale($before);
            }
        };

        // The sweep already runs after the answer has gone, and one deferred there is never run.
        app()->bound('sweeping') ? $run() : defer($run);
    }

    private function lines(Order $order): string
    {
        $lines = $order->items->map(fn ($item) => $item->quantity.' × '.$item->label().' — '.$order->money($item->price * $item->quantity));

        if ($order->discount) {
            $lines->push(__('Code :code', ['code' => $order->code]).' — -'.$order->money($order->discount));
        }

        if ($order->shipping_name) {
            $lines->push(Own::t($order->shipping_name).' — '.$order->money($order->shipping));
        }

        if ($order->tax) {
            $lines->push(Own::t($order->tax_name).' — '.$order->money($order->tax));
        }

        if ($order->gift_amount) {
            $lines->push(__('Gift card').' — -'.$order->money($order->gift_amount));
        }

        $lines->push(__('Total: :total', ['total' => $order->money($order->total)]));

        // The cards bought, for whoever is to have them.
        foreach (\App\Models\GiftCard::where('order_id', $order->id)->where('void', false)->get() as $card) {
            $lines->push(__('Gift card code: :code (:amount)', ['code' => $card->code, 'amount' => $order->money($card->amount)]));
        }

        if ($plan = $order->plan()->first()) {
            $lines->push($plan->progress());
        }

        return $lines->implode("\n");
    }

    private function tellBuyer(Order $order, \Closure $title, \Closure $body): void
    {
        $url = url("/order/{$order->token}");
        $account = $order->user_id ? User::find($order->user_id) : null;

        // Someone signed in when they bought is told on their devices too.
        if ($account && $account->email === mb_strtolower($order->email)) {
            app(Notifier::class)->send([$account], $title, $body, $url);

            return;
        }

        Languages::in($order->language, fn () => Mail::to($order->email, $order->name)->send(new SiteNotice($title(), $body(), $url)));

        if ($account) {
            Languages::in($account->preferredLocale(), fn () => app(Push::class)->send([$account->id], $title(), $body(), $url));
        }
    }

    private function tellStaff(Order $order, ?\Closure $title = null): void
    {
        $store = Setting::group('store');
        $chosen = User::whereIn('id', $store['notify'] ?? [])->get()->filter(fn (User $user) => Gate::forUser($user)->allows('orders'));
        $addresses = $store['emails'] ?? [];

        // With nobody chosen, those who run the site are told.
        if ($chosen->isEmpty() && $addresses === []) {
            $chosen = User::all()->filter(fn (User $user) => Gate::forUser($user)->allows('orders'));
        }

        app()->setLocale(Languages::site());
        app(Notifier::class)->send($chosen, $title ?? fn () => __('New order :number', ['number' => $order->number()]),
            fn () => $order->name."\n".$this->lines($order), url("/admin/orders/{$order->id}"), $addresses, 'order');
    }
}
