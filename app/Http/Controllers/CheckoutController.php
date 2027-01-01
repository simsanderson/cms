<?php

namespace App\Http\Controllers;

use App\Models\DiscountCode;
use App\Models\GiftCard;
use App\Models\Order;
use App\Models\Product;
use App\Services\Orders;
use App\Services\PaymentPlans;
use App\Services\PayPal;
use App\Services\TaxFiles;
use App\Services\Payments;
use App\Services\Usps;
use App\Support\Cart;
use App\Support\Countries;
use App\Support\Money;
use App\Support\Own;
use App\Support\Regions;
use App\Support\Shipping;
use App\Support\Tax;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/** From the cart to a paid order: who it is for, how it is sent, then PayPal. */
class CheckoutController extends Controller
{
    public function show(Request $request)
    {
        $lines = Cart::lines($request->user());

        if ($lines->isEmpty()) {
            return redirect('/cart');
        }

        $physical = $lines->contains(fn ($line) => $line->kind === 'physical');

        return view('shop.checkout', ['off' => Cart::off($lines), 'lines' => $lines, 'physical' => $physical, 'where' => $physical || Tax::charged(), 'countries' => Countries::all()]);
    }

    public function store(Request $request, Usps $usps)
    {
        // An earlier try whose payment is still not known must be settled first, or it could be paid twice.
        $earlier = Order::where('token', (string) $request->session()->get('order'))->first();

        if ($earlier && Payments::unconfirmed($earlier) && in_array($found = app(Payments::class)->check($earlier), ['paid', 'held', 'unknown'], true)) {
            if ($found !== 'unknown') {
                $this->emptyCart($earlier);
            }

            return redirect('/order/'.$earlier->token)->withErrors($found === 'unknown' ? ['order' => __('We are still checking your last payment. Please do not pay again.')] : []);
        }

        if ($earlier) {
            app(PaymentPlans::class)->release($earlier);
        }

        $lines = Cart::lines($request->user());

        if ($lines->isEmpty()) {
            return redirect('/cart');
        }

        if ($lines->contains(fn ($line) => $line->stock !== null && $line->quantity > $line->stock)) {
            return redirect('/cart')->withErrors(['cart' => __('There is not enough left of something in your cart.')]);
        }

        $physical = $lines->contains(fn ($line) => $line->kind === 'physical');
        $sent = fn (array $more) => [Rule::excludeIf(! $physical), ...$more];
        // Tax depends on where the buyer is, even for something that is not sent.
        $where = fn (array $more) => [Rule::excludeIf(! $physical && ! Tax::charged()), ...$more];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address.line1' => $sent(['required', 'string', 'max:200']),
            'address.line2' => $sent(['nullable', 'string', 'max:200']),
            'address.city' => $sent(['required', 'string', 'max:100']),
            'address.region' => $where(['nullable', 'string', 'max:100']),
            'address.postcode' => $where(['nullable', 'string', 'max:30']),
            'address.country' => $where(['required', Rule::in(explode(' ', Countries::CODES))]),
        ], [], [
            'name' => __('Name'), 'email' => __('Email'), 'address.line1' => __('Address'), 'address.city' => __('Town or city'), 'address.country' => __('Country'),
        ]);

        $country = $data['address']['country'] ?? '';

        // Where tax goes by state, the state has to be one that can be told.
        $looked = $country === 'US' && TaxFiles::states() !== [];

        if (Regions::known($country) && ($looked || collect(Tax::rates())->contains(fn (array $one) => $one['country'] === $country && $one['region'] !== ''))
            && ! Regions::exists($country, Regions::code($country, $data['address']['region'] ?? null))) {
            return back()->withInput()->withErrors(['address.region' => __('Enter your state or province, such as TX.')]);
        }

        // And where tax goes by postal code, a blank one would charge too little.
        $state = Regions::code($country, $data['address']['region'] ?? null);
        $looked = TaxFiles::covers($country, $state);

        if (($looked && ! preg_match('/^\s*\d{5}/', (string) ($data['address']['postcode'] ?? '')))
            || (blank($data['address']['postcode'] ?? null) && collect(Tax::rates())->contains(fn (array $one) => $one['country'] === $country && $one['postcode'] !== ''))) {
            return back()->withInput()->withErrors(['address.postcode' => __('Enter your postal code.')]);
        }

        $subtotal = $lines->sum(fn ($line) => $line->price * $line->quantity);

        // The last four of the ZIP code tell city from county, where the post office will say them.
        if ($looked && ($plus4 = $usps->plus4($data['address']['line1'] ?? '', $data['address']['city'] ?? '', $state, trim($data['address']['postcode'])))) {
            $data['address']['zip4'] = $plus4;
        }

        $byUsps = $usps->reaches($country);

        if ($byUsps && Usps::home($country) && $physical && ! preg_match('/^\s*\d{5}/', (string) ($data['address']['postcode'] ?? ''))) {
            return back()->withInput()->withErrors(['address.postcode' => __('Enter your ZIP code.')]);
        }

        if ($physical && ! $byUsps && $this->charged($usps) && Shipping::for($country, 1, $subtotal, $lines->map(fn ($line) => $line->product->ship_class)->all()) === []) {
            return back()->withInput()->withErrors(['address.country' => __('We do not send to that country.')]);
        }

        $off = Cart::off($lines);
        $discount = array_sum($off);
        $typed = Cart::code();
        $code = $typed && ($discount || ($physical && $typed->sendsFree($subtotal))) ? $typed->code : null;

        $order = DB::transaction(function () use ($request, $data, $lines, $subtotal, $off, $discount, $code) {
            // Going back to change something keeps one order, not a pile of them.
            $order = Order::where('token', (string) $request->session()->get('order'))->where('status', 'waiting')->where('stock_taken', false)->first()
                ?? new Order(['token' => Str::random(40)]);
            $order->fill([
                'user_id' => $request->user()?->id, 'name' => $data['name'], 'email' => $data['email'], 'phone' => $data['phone'] ?? null,
                'address' => $data['address'] ?? null, 'language' => app()->getLocale(), 'status' => 'waiting', 'currency' => Money::currency(),
                'gift_amount' => 0, 'subtotal' => $subtotal, 'shipping' => 0, 'shipping_name' => null, 'tax' => 0, 'tax_name' => null, 'discount' => $discount, 'code' => $code, 'total' => $subtotal - $discount, 'paypal_order' => null,
            ])->save();
            $order->items()->delete();

            foreach ($lines as $i => $line) {
                $order->items()->create([
                    'product_id' => $line->product->id, 'variant_id' => $line->choice?->id, 'title' => $line->product->shown('title'),
                    'choice' => $line->choice ? Own::t($line->choice->name) : null, 'sku' => $line->choice?->sku ?: $line->product->sku, 'kind' => $line->kind,
                    'file_id' => $line->choice?->file_id ?? $line->product->file_id, 'price' => $line->price, 'quantity' => $line->quantity, 'discount' => $off[$i], 'taxable' => $line->product->taxable,
                    'weight' => $line->choice?->weight ?? $line->product->weight, 'media_mail' => $line->product->media_mail,
                ]);
            }

            return $order;
        });

        $request->session()->put('order', $order->token);

        return redirect('/order/'.$order->token);
    }

    public function order(string $token)
    {
        $order = $this->find($token);

        $offer = $order->status === 'waiting' && ($order->enrolls() || $order->tuition()) ? app(PaymentPlans::class)->offer($order) : null;

        return response()->view('shop.order', ['card' => $order->status === 'waiting' && $this->takesGifts($order) ? GiftCard::usable($order->gift_code, $order->currency) : null, 'gifts' => $order->status === 'waiting' && $this->takesGifts($order), 'order' => $order, 'methods' => $this->methods($order), 'offer' => $offer])
            // The address is the only key to it, so it is passed on to no one.
            ->header('Referrer-Policy', 'no-referrer')->header('Cache-Control', 'private, no-store');
    }

    /** A code for a course or program, typed on its order; goods have theirs typed in the cart. */
    public function code(Request $request, string $token)
    {
        $order = $this->find($token);
        $page = redirect('/order/'.$order->token);
        abort_unless($order->enrolls() && $order->user_id === $request->user()?->id, 404);
        $typed = (string) $request->validate(['code' => ['nullable', 'string', 'max:40']])['code'];
        // Not while the buyer's payment is being taken.
        $lock = Cache::lock('order:'.$order->id, 60);

        if (! $lock->get()) {
            return $page;
        }

        try {
            $order->refresh()->load('items');

            if ($order->status !== 'waiting' || $order->stock_taken) {
                return $page;
            }

            $code = DiscountCode::named($typed);
            $off = $code?->off($order->items->map->line()->values()->all()) ?? [];

            if (filled($typed) && ! array_sum($off)) {
                return $page->withInput()->withErrors(['code' => __('That code cannot be used on this.')]);
            }

            foreach ($order->items->values() as $i => $item) {
                $item->update(['discount' => $off[$i] ?? 0]);
            }

            // A payment already started was for the old amount.
            $order->update([
                'discount' => array_sum($off), 'code' => array_sum($off) ? $code->code : null,
                'tax' => 0, 'tax_name' => null, 'total' => $order->subtotal - array_sum($off), 'paypal_order' => null,
            ]);
        } finally {
            $lock->release();
        }

        return $page;
    }

    /** A gift card's code, typed on the order; left empty it is taken off again. */
    public function gift(Request $request, string $token)
    {
        $order = $this->find($token);
        $page = redirect('/order/'.$order->token);
        abort_unless($this->takesGifts($order), 404);
        $typed = (string) $request->validate(['gift' => ['nullable', 'string', 'max:40']])['gift'];

        if ($order->status !== 'waiting' || $order->stock_taken) {
            return $page;
        }

        $card = GiftCard::usable($typed, $order->currency);

        if (filled($typed) && ! $card) {
            return $page->withErrors(['gift' => __('That gift card cannot be used here.')]);
        }

        // A payment already started was for the old amount.
        $order->update(['gift_code' => $card?->code, 'gift_amount' => 0, 'total' => $order->subtotal - $order->discount, 'shipping' => 0, 'shipping_name' => null, 'tax' => 0, 'tax_name' => null, 'paypal_order' => null]);

        return $page;
    }

    /** Goods only: not courses or tuition, and a card is not bought with a card. */
    private function takesGifts(Order $order): bool
    {
        return ! $order->enrolls() && ! $order->tuition() && ! $order->items->contains('kind', 'giftcard');
    }

    public function pay(Request $request, string $token, Orders $orders, PayPal $paypal)
    {
        $order = $this->find($token);
        $back = fn (string $why) => redirect('/order/'.$order->token)->withErrors(['order' => $why]);

        if ($order->status !== 'waiting') {
            return redirect('/order/'.$order->token);
        }

        if (Payments::unconfirmed($order)) {
            return match (app(Payments::class)->check($order)) {
                'paid', 'held' => tap(redirect('/order/'.$order->token), fn () => $this->emptyCart($order)),
                'released' => $back(__('No money was taken. You can pay now.')),
                default => $back(__('We are still checking your last payment. Please do not pay again.')),
            };
        }

        $plan = $order->plan;

        // Set payments already agreed to must not be paid for a second time.
        if ($plan?->running() && ($found = app(PaymentPlans::class)->check($plan)) !== 'waiting') {
            if ($found === 'unknown') {
                return $back(__('We are still checking your last payment. Please do not pay again.'));
            }

            if ($found !== 'none') {
                return redirect('/order/'.$order->token);
            }
        }

        app(PaymentPlans::class)->release($order);
        $order->refresh();

        if (! $orders->stillOffered($order, $request->user())) {
            if ($order->enrolls()) {
                return $back($request->user() ? __('This is no longer offered as it was. Please go to its page and enroll again.') : __('Sign in to the account you enrolled with to pay.'));
            }

            if ($order->tuition()) {
                return $request->user() ? redirect('/academy/account')->withErrors(['amount' => __('What you owe has changed. Please start the payment again.')])
                    : $back(__('Sign in to the account you enrolled with to pay.'));
            }

            return redirect('/cart')->withErrors(['cart' => __('Something has changed since you made this order. Please check your cart and order again.')]);
        }

        $methods = $this->methods($order);

        if ($order->shipped() && $this->charged(app(Usps::class))) {
            $wanted = $request->input('method');
            // The one they picked, at today's price; never another in its place.
            $method = $wanted === null ? ($methods[0] ?? null) : collect($methods)->firstWhere('name', $wanted);

            if (! $method) {
                return $back($methods ? __('That way of sending is not available just now. Please choose again.') : __('We could not work out the cost of sending. Please try again later.'));
            }

            $order->fill(['shipping' => $method['price'], 'shipping_name' => $method['name']]);
        } else {
            $order->fill(['shipping' => 0, 'shipping_name' => null]);
        }

        $tax = $order->taxWith($order->shipping);
        $due = $order->subtotal - $order->discount + $order->shipping + $tax;
        // A card pays what it can; set payments are for the whole price.
        $card = $this->takesGifts($order) && $request->input('how') !== 'parts' ? GiftCard::usable($order->gift_code, $order->currency) : null;
        $gift = $card ? min($card->balance, $due) : 0;
        $order->fill(['tax' => $tax, 'tax_name' => $tax ? Tax::name() : null, 'gift_amount' => $gift, 'total' => $due - $gift])->save();

        // Nothing to pay: it is done.
        if ($order->total === 0) {
            if (! $orders->takeStock($order)) {
                return $back(__('There is not enough left of something in your cart.'));
            }

            $order->update(['status' => 'paid', 'paid_at' => now()]);
            $this->emptyCart($order);
            $orders->paid($order);

            return redirect('/order/'.$order->token);
        }

        if (! $paypal->configured()) {
            return $back(__('This site cannot take payments yet.'));
        }

        if ($request->input('how') === 'parts') {
            $plans = app(PaymentPlans::class);

            if (! $offer = $plans->offer($order)) {
                return $back(__('Set payments are not offered for this.'));
            }

            // Set aside now, as for a single payment, or one use of a code could start any number of them.
            if (! $orders->takeStock($order)) {
                return $back(__('That code has been used up.'));
            }

            try {
                $url = $plans->start($order, $offer);
            } catch (Throwable $e) {
                report($e);
                $orders->giveStockBack($order);

                return $back(__('The payment could not be started. Please try again later.'));
            }

            return $url ? redirect()->away($url) : redirect('/order/'.$order->token);
        }

        try {
            $made = $paypal->createOrder(Money::typed($order->total, $order->currency), $order->currency, __('Order :number', ['number' => $order->number()]),
                url("/order/{$order->token}/paid"), url("/order/{$order->token}"), 'shop-'.Str::uuid());
        } catch (Throwable $e) {
            report($e);

            return $back(__('The payment could not be started. Please try again later.'));
        }

        $order->update(['paypal_order' => $made['id'], 'live' => $paypal->live()]);

        return redirect()->away($made['url']);
    }

    /** PayPal sends the buyer back here once they agree to set payments. */
    public function plan(string $token, PaymentPlans $plans)
    {
        $order = $this->find($token);

        if ($order->plan) {
            $plans->check($order->plan);
        }

        return redirect('/order/'.$order->token);
    }

    /** PayPal sends the buyer back here once they approve; only now is the money taken. */
    public function paid(Request $request, string $token, Orders $orders, PayPal $paypal)
    {
        $order = $this->find($token);
        $page = redirect('/order/'.$order->token);

        if ($order->paypal_order === null || $order->paypal_order !== (string) $request->query('token')) {
            return $page;
        }

        // One request at a time, or a double load would tell everyone twice.
        $lock = Cache::lock('order:'.$order->id, 60);

        if (! $lock->get()) {
            return $page;
        }

        try {
            $order->refresh()->load('items');

            if ($order->status !== 'waiting') {
                return $page;
            }

            if (! $orders->takeStock($order)) {
                return $page->withErrors(['order' => __('Sorry, something in your order has just sold out, or the gift card has been used. You have not been charged.')]);
            }

            try {
                $answer = $paypal->capture($order->paypal_order, 'capture-'.$order->paypal_order);
            } catch (Throwable $e) {
                report($e);

                // The answer may have been lost after the money moved, so ask what happened.
                try {
                    $answer = $paypal->order($order->paypal_order);
                } catch (Throwable $again) {
                    report($again);

                    return $page->withErrors(['order' => __('We could not confirm the payment. Please do not pay again; we will check it.')]);
                }
            }

            if (! $order->settle($answer)) {
                $orders->giveStockBack($order);

                return $page->withErrors(['order' => __('The payment did not go through. Please try again.')]);
            }

            $this->emptyCart($order);
            $orders->paid($order);

            return $page;
        } finally {
            $lock->release();
        }
    }

    public function file(string $token, int $item)
    {
        $order = $this->find($token);
        abort_unless($order->open(), 404);
        $file = $order->items->firstWhere('id', $item)?->file;
        abort_unless($file && Storage::disk($file->disk)->exists($file->path), 404);

        return Storage::disk($file->disk)->download($file->path, $file->name.'.'.$file->ext, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** Paying for a course leaves the shopping cart as it was. */
    private function emptyCart(Order $order): void
    {
        if (! $order->enrolls() && ! $order->tuition()) {
            Cart::clear();
        }
    }

    private function find(string $token): Order
    {
        return Order::with('items.file')->where('token', $token)->firstOrFail();
    }

    /** Whether this site charges for sending at all. */
    private function charged(Usps $usps): bool
    {
        return Shipping::methods() !== [] || $usps->on();
    }

    /** @return list<array{name: string, price: int}> the site's own ways, then what USPS asks */
    private function methods(Order $order): array
    {
        if (! $order->shipped()) {
            return [];
        }

        $methods = Shipping::for($order->address['country'] ?? '', (int) $order->items->where('kind', 'physical')->sum('quantity'), $order->subtotal - $order->discount,
            Product::whereKey($order->items->pluck('product_id')->filter())->pluck('ship_class')->all());

        // USPS prices are in dollars.
        if ($order->currency === 'USD') {
            foreach (app(Usps::class)->rates($order->items, $order->address['postcode'] ?? null, $order->address['country'] ?? '') as $rate) {
                $methods[] = ['name' => $rate['name'], 'price' => Money::keep($rate['dollars'], 'USD')];
            }
        }

        if (DiscountCode::named($order->code)?->sendsFree($order->subtotal)) {
            $methods = array_map(fn (array $one) => ['price' => 0] + $one, $methods);
        }

        return $methods;
    }
}
