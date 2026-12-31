<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use App\Services\Orders;
use App\Services\PaymentPlans;
use App\Services\Payments;
use App\Support\Act;
use App\Support\Countries;
use App\Support\Field;
use App\Support\Money;
use App\Support\PirateShip;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Throwable;

class OrdersController extends ListController
{
    protected array $searchable = ['name', 'email'];

    protected array $sortable = ['id', 'name', 'status'];

    protected string $defaultSort = 'id';

    protected string $defaultDirection = 'desc';

    protected function title(): string
    {
        return __('Orders');
    }

    /** By the number buyers and staff know it by. */
    protected function searchMore(Builder $query, string $search): void
    {
        $number = ltrim($search, '# ');

        if (ctype_digit($number)) {
            $query->orWhere('old_number', $number);
        }

        if (ctype_digit($number) && $number > 1000) {
            $query->orWhere('id', (int) $number - 1000);
        }
    }

    protected function query(Request $request): Builder
    {
        return Order::query();
    }

    protected function columns(): array
    {
        return ['id' => __('Order'), 'date' => __('Date'), 'name' => __('Name'), 'total' => __('Total'), 'status' => __('Status')];
    }

    protected function cells(Model $order): array
    {
        return [
            'id' => $order->number(), 'date' => $order->created_at->translatedFormat('j M Y'), 'name' => $order->name,
            'total' => $order->money($order->total), 'status' => $order->statusLabel().($order->live || $order->paypal_order === null ? '' : ' · '.__('Test')),
        ];
    }

    protected function headerActions(): array
    {
        return [
            auth()->user()->can('sites') && auth()->user()->reachableSites()->exists() ? Act::go(__('All sites'), '/admin/orders/all') : null,
            Act::go(__('Spreadsheet for Pirate Ship'), '/admin/orders/pirate-ship', true),
            Act::form(__('Add tracking numbers'), '/admin/orders/tracking', [
                Field::make('tracking', __('Paste them here'), 'textarea', help: __('One order on each line: order number, tracking number. A spreadsheet with its headings, naming the order and tracking columns, works too. Each buyer is told by email.')),
            ], ['tracking' => ''], submit: __('Mark as sent')),
        ];
    }

    /** Paid orders still to be sent, for Pirate Ship to make labels from. */
    public function spreadsheet()
    {
        $orders = Order::real()->with('items')->where('status', 'paid')->orderBy('id')->get()->filter->shipped();

        return response()->streamDownload(fn () => print (PirateShip::sheet($orders)), 'orders-'.now()->format('Y-m-d').'.csv',
            ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    public function tracking(Request $request, Orders $orders)
    {
        $found = PirateShip::tracking($request->validate(['tracking' => ['required', 'string', 'max:100000']])['tracking']);
        $sent = 0;
        $missed = [];

        foreach ($found as $number => $tracking) {
            $order = Order::with('items')->where('status', 'paid')
                ->where(fn (Builder $query) => $query->where('old_number', (string) $number)->orWhere(fn (Builder $query) => $query->whereNull('old_number')->whereKey($number - 1000)))->first();

            if (! $order) {
                $missed[] = $number;

                continue;
            }

            $order->update(['status' => 'sent', 'tracking' => $tracking, 'sent_at' => now()]);
            $orders->sent($order);
            $sent++;
        }

        if (! $found) {
            throw ValidationException::withMessages(['tracking' => __('No order numbers with tracking numbers were found in that.')]);
        }

        Notice::success(__(':count marked as sent', ['count' => $sent]), $missed ? __('Not waiting to be sent: :orders', ['orders' => implode(', ', $missed)]) : null);

        return back();
    }

    protected function actions(Model $order): array
    {
        return [Act::go(__('Open'), "/admin/orders/{$order->id}")];
    }

    public function show(Request $request, int $id)
    {
        $order = Order::with('items')->findOrFail($id);
        $address = $order->address;

        return Inertia::render('order', [
            'title' => __('Order :number', ['number' => $order->number()]),
            'order' => [
                'id' => $order->id, 'status' => $order->status, 'statusLabel' => $order->statusLabel(),
                'moneyBack' => $order->money_back, 'test' => $order->paypal_order !== null && ! $order->live, 'paypal' => $order->paypal_order !== null,
                'date' => $order->created_at->translatedFormat('j M Y, H:i'),
                'name' => $order->name, 'email' => $order->email, 'phone' => $order->phone,
                'address' => $address ? array_values(array_filter([
                    $address['line1'] ?? null, $address['line2'] ?? null,
                    trim(implode(' ', array_filter([$address['city'] ?? null, $address['region'] ?? null, $address['postcode'] ?? null]))),
                    Countries::name($address['country'] ?? ''),
                ])) : [],
                'items' => $order->items->map(fn ($item) => [
                    'id' => $item->id, 'label' => $item->label(), 'sku' => $item->sku, 'quantity' => $item->quantity, 'total' => $order->money($item->price * $item->quantity),
                ]),
                'shipping' => $order->shipping_name ? ['name' => $order->shipping_name, 'price' => $order->money($order->shipping)] : null,
                'discount' => $order->discount ? ['name' => __('Code :code', ['code' => $order->code]), 'price' => '-'.$order->money($order->discount)] : null,
                'tax' => $order->tax ? ['name' => $order->tax_name, 'price' => $order->money($order->tax)] : null,
                'total' => $order->money($order->total), 'refunded' => $order->refunded ? $order->money($order->refunded) : null,
                'refundable' => $request->user()->can('users') ? Money::typed(app(Payments::class)->refundable($order), $order->currency) : '0', 'physical' => $order->shipped(), 'tracking' => $order->tracking ?? '',
                'link' => url("/order/{$order->token}"),
            ],
        ]);
    }

    public function send(Request $request, int $id, Orders $orders)
    {
        $order = Order::with('items')->findOrFail($id);
        $data = $request->validate(['tracking' => ['nullable', 'string', 'max:200']]);
        abort_unless(in_array($order->status, ['paid', 'sent'], true), 409);

        // Already on its way: only the number is being put right.
        if ($order->status === 'sent') {
            $order->fill(['tracking' => $data['tracking'] ?? null]);
            $changed = $order->isDirty('tracking');
            $order->save();

            if ($changed && filled($order->tracking)) {
                $orders->tracked($order);
            }

            Notice::success(__('Saved'));

            return back();
        }

        $order->update(['status' => 'sent', 'tracking' => $data['tracking'] ?? null, 'sent_at' => now()]);
        $orders->sent($order);
        Notice::success(__('Marked as sent. The buyer is told by email.'));

        return back();
    }

    public function cancel(int $id, Orders $orders)
    {
        $order = Order::with('items')->findOrFail($id);
        $lock = Cache::lock('order:'.$order->id, 60);

        // Not while the buyer's payment is being taken.
        if (! $lock->get()) {
            Notice::error(__('Not cancelled'), __('A payment is being taken. Try again in a minute.'));

            return back();
        }

        try {
            $order->refresh();
            $was = $order->status;

            // Goods already sent are not back on the shelf.
            if ($was !== 'sent') {
                $orders->giveStockBack($order);
            }

            $order->update(['status' => 'cancelled']);

            if (in_array($was, ['held', 'paid', 'sent'], true)) {
                $orders->cancelled($order);
            }
        } finally {
            $lock->release();
        }

        Notice::success(__('Cancelled'));

        return back();
    }

    /** Money sent back through PayPal. It cannot be undone, so only those who run the site may. */
    public function refund(Request $request, int $id, Payments $payments)
    {
        $order = Order::findOrFail($id);
        $data = $request->validate(['amount' => ['required', 'numeric', 'gt:0', 'max:1000000000']]);

        if ($wrong = $payments->refund($order, Money::keep($data['amount'], $order->currency))) {
            throw ValidationException::withMessages(['amount' => $wrong]);
        }

        Notice::success(__('PayPal is sending the money back'), __('The buyer is told by email.'));

        return back();
    }

    /** Asks PayPal where the money is: held, lost on the way, or given back. */
    public function check(int $id, Payments $payments)
    {
        $order = Order::findOrFail($id);
        abort_unless($order->paypal_order !== null && $order->status !== 'cancelled', 409);

        match ($payments->check($order)) {
            'paid' => Notice::success(__('PayPal has the money. The order is paid.')),
            'held' => Notice::success(__('PayPal is still holding the money.')),
            'released' => Notice::stay(__('PayPal took no money'), __('The stock is returned to the shop.')),
            'returned' => Notice::stay(__('PayPal gave the money back'), __('The order is cancelled.')),
            'part' => Notice::stay(__('PayPal gave part of the money back')),
            default => Notice::error(__('PayPal gave no clear answer')),
        };

        return back();
    }

    public function destroy(int $id)
    {
        $order = Order::findOrFail($id);
        // What was paid for is kept.
        abort_unless(in_array($order->status, ['waiting', 'cancelled'], true) && ! $order->stock_taken, 409);

        // With the record gone, nothing here could stop charges agreed to later.
        if ($order->plan?->running() && ! app(PaymentPlans::class)->stop($order->plan)) {
            Notice::error(__('PayPal would not stop them just now'), __('It will be tried again. You can also cancel it in PayPal.'));

            return back();
        }

        if ($order->plan()->where('status', 'pending')->whereNotNull('subscription')->exists()) {
            Notice::error(__('Cancel it first, and delete it in a few days'), __('The buyer could still agree to the payments on PayPal.'));

            return back();
        }

        $order->delete();
        Notice::success(__('Deleted'));

        return redirect('/admin/orders');
    }

    protected function filters(): array
    {
        return ['status' => ['label' => __('Status'), 'options' => ['paid' => __('Paid'), 'sent' => __('Sent'), 'held' => __('Held by PayPal'), 'new' => __('Not paid'), 'cancelled' => __('Cancelled')],
            'apply' => fn ($query, string $value) => $query->where('status', $value)]];
    }

    protected function about(): ?string
    {
        return __('Everything bought on the site. Open one to send, cancel or refund it.');
    }
}
