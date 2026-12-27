<?php

namespace App\Http\Controllers\Admin;

use App\Models\Order;
use App\Services\Orders;
use App\Services\PayPal;
use App\Support\Act;
use App\Support\Countries;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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

    protected function actions(Model $order): array
    {
        return [Act::go(__('Open'), "/admin/orders/{$order->id}")];
    }

    public function show(int $id)
    {
        $order = Order::with('items')->findOrFail($id);
        $address = $order->address;

        return Inertia::render('order', [
            'title' => __('Order :number', ['number' => $order->number()]),
            'order' => [
                'id' => $order->id, 'status' => $order->status, 'statusLabel' => $order->statusLabel(),
                'test' => $order->paypal_order !== null && ! $order->live, 'paypal' => $order->paypal_order !== null,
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
                'tax' => $order->tax ? ['name' => $order->tax_name, 'price' => $order->money($order->tax)] : null,
                'total' => $order->money($order->total), 'physical' => $order->shipped(), 'tracking' => $order->tracking ?? '',
                'link' => url("/order/{$order->token}"),
            ],
        ]);
    }

    public function send(Request $request, int $id, Orders $orders)
    {
        $order = Order::with('items')->findOrFail($id);
        $data = $request->validate(['tracking' => ['nullable', 'string', 'max:200']]);
        abort_unless($order->status === 'paid', 409);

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
            $orders->giveStockBack($order);
            $order->update(['status' => 'cancelled']);
        } finally {
            $lock->release();
        }

        Notice::success(__('Cancelled'));

        return back();
    }

    /** Asks PayPal where the money is, for a payment that was held or whose answer was lost. */
    public function check(int $id, Orders $orders, PayPal $paypal)
    {
        $order = Order::with('items')->findOrFail($id);
        abort_unless($order->paypal_order !== null && in_array($order->status, ['waiting', 'held'], true), 409);

        try {
            $settled = $order->settle($paypal->order($order->paypal_order));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('PayPal did not answer'));

            return back();
        }

        if ($settled && $order->status === 'paid') {
            // Staff hear of it now; the stock may already be set aside.
            $orders->takeStock($order);
            $orders->paid($order);
            Notice::success(__('PayPal has the money. The order is paid.'));
        } else {
            Notice::success(__('PayPal does not have the money yet.'));
        }

        return back();
    }

    public function destroy(int $id)
    {
        $order = Order::findOrFail($id);
        // What was paid for is kept.
        abort_unless(in_array($order->status, ['waiting', 'cancelled'], true) && ! $order->stock_taken, 409);
        $order->delete();
        Notice::success(__('Deleted'));

        return redirect('/admin/orders');
    }
}
