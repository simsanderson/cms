<?php

namespace App\Support;

use App\Models\Order;
use App\Services\Orders;
use Illuminate\Support\Facades\Cache;

/**
 * Orders written the way WooCommerce's REST API writes them, which Pirate Ship reads.
 * A paid order is "processing" there and a sent one "completed".
 */
class Woo
{
    public const VERSIONS = ['v1', 'v2', 'v3'];

    public const STATUSES = ['paid' => 'processing', 'sent' => 'completed'];

    private const LOG = 'woo-calls';

    /** @return array<string, mixed> */
    public static function order(Order $order): array
    {
        $money = fn (int $kept) => Money::typed($kept, $order->currency) ?: '0';
        $address = $order->address ?? [];
        $words = preg_split('/\s+/', trim($order->name));
        $last = count($words) > 1 ? array_pop($words) : '';
        $time = fn ($at) => $at?->copy()->utc()->format('Y-m-d\TH:i:s');
        $to = [
            'first_name' => implode(' ', $words), 'last_name' => $last, 'company' => '',
            'address_1' => $address['line1'] ?? '', 'address_2' => $address['line2'] ?? '', 'city' => $address['city'] ?? '',
            'state' => Regions::code($address['country'] ?? '', $address['region'] ?? ''), 'postcode' => $address['postcode'] ?? '', 'country' => $address['country'] ?? '',
        ];
        $link = url('/wp-json/wc/v3/orders/'.$order->id);

        return [
            'id' => $order->id, 'parent_id' => 0, 'number' => (string) $order->number(), 'order_key' => 'wc_order_'.$order->id,
            'status' => self::STATUSES[$order->status] ?? 'pending', 'currency' => $order->currency,
            'date_created' => $time($order->created_at), 'date_created_gmt' => $time($order->created_at),
            'date_modified' => $time($order->updated_at), 'date_modified_gmt' => $time($order->updated_at),
            'date_paid' => $time($order->paid_at), 'date_paid_gmt' => $time($order->paid_at),
            'date_completed' => $time($order->sent_at), 'date_completed_gmt' => $time($order->sent_at),
            'discount_total' => $money($order->discount), 'discount_tax' => $money(0),
            'shipping_total' => $money($order->shipping), 'shipping_tax' => $money(0),
            'cart_tax' => $money($order->tax), 'total_tax' => $money($order->tax), 'total' => $money($order->total),
            'prices_include_tax' => false, 'customer_id' => (int) $order->user_id, 'customer_note' => '',
            'billing' => $to + ['email' => $order->email, 'phone' => (string) $order->phone],
            'shipping' => $to,
            'payment_method' => 'paypal', 'payment_method_title' => 'PayPal', 'transaction_id' => (string) $order->capture,
            'line_items' => $order->items->where('kind', 'physical')->map(fn ($item) => [
                'id' => $item->id, 'name' => $item->label(), 'product_id' => (int) $item->product_id, 'variation_id' => (int) $item->variant_id,
                'quantity' => $item->quantity, 'sku' => (string) $item->sku, 'price' => (float) $money($item->price),
                'subtotal' => $money($item->price * $item->quantity), 'total' => $money($item->price * $item->quantity - $item->discount),
                'subtotal_tax' => $money(0), 'total_tax' => $money(0), 'tax_class' => '', 'taxes' => [], 'meta' => [], 'meta_data' => [],
            ])->values()->all(),
            'shipping_lines' => $order->shipping_name ? [['id' => $order->id, 'method_title' => $order->shipping_name, 'method_id' => 'flat_rate', 'total' => $money($order->shipping), 'total_tax' => $money(0), 'taxes' => []]] : [],
            'tax_lines' => [], 'fee_lines' => [], 'coupon_lines' => [], 'refunds' => [], 'meta_data' => [],
            '_links' => ['self' => [['href' => $link]], 'collection' => [['href' => url('/wp-json/wc/v3/orders')]]],
        ];
    }

    /** The tracking number in the words Pirate Ship writes on an order, or nothing. */
    public static function tracking(string $note): ?string
    {
        // USPS numbers are sometimes written in groups of four.
        if (preg_match('/\b9\d{3}(?: ?\d{4}){4}(?: ?\d{2})?\b/', $note, $found)) {
            return str_replace(' ', '', $found[0]);
        }

        preg_match_all('/\b(?=(?:[A-Z]*\d){8})[A-Z0-9]{10,34}\b/', strip_tags($note).' '.$note, $all);

        return $all[0][0] ?? null;
    }

    /** Tells the buyer of a sent order, once. */
    public static function tell(Order $order): void
    {
        if (Order::whereKey($order->id)->whereNotNull('untold_since')->update(['untold_since' => null])) {
            app(Orders::class)->sent($order->load('items'));
        }
    }

    /** What the service asked for lately, so a connection that fails can be looked into. */
    public static function record(string $method, string $path, int $status): void
    {
        Cache::put(self::LOG, array_slice([['at' => now()->toIso8601String(), 'method' => $method, 'path' => mb_substr($path, 0, 300), 'status' => $status], ...self::calls()], 0, 40), now()->addDays(14));
    }

    /** @return list<array{at: string, method: string, path: string, status: int}> */
    public static function calls(): array
    {
        return Cache::get(self::LOG, []);
    }
}
