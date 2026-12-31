<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\ShopKey;
use App\Support\Woo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/** As much of WooCommerce's REST API as sending parcels needs. */
class WooController extends Controller
{
    public function index()
    {
        return ['name' => config('app.name'), 'url' => url('/'), 'home' => url('/'), 'namespaces' => array_map(fn ($v) => "wc/$v", Woo::VERSIONS)];
    }

    public function version(string $version)
    {
        $routes = [];

        foreach (['', '/orders', '/orders/(?P<id>[\d]+)', '/orders/(?P<order_id>[\d]+)/notes'] as $path) {
            $routes["/wc/$version$path"] = ['namespace' => "wc/$version", 'methods' => ['GET', 'POST', 'PUT']];
        }

        return ['namespace' => "wc/$version", 'routes' => $routes];
    }

    public function orders(Request $request)
    {
        if ($refused = $this->refused($request)) {
            return $refused;
        }

        $asked = array_filter(explode(',', implode(',', (array) ($request->query('status') ?? $request->input('filter.status') ?? 'any'))));
        $ours = array_keys(array_filter(Woo::STATUSES, fn (string $theirs) => in_array('any', $asked, true) || in_array($theirs, $asked, true)));
        $per = min(100, max(1, (int) ($request->query('per_page') ?: 10)));
        $page = max(1, (int) ($request->query('page') ?: 1));

        $query = Order::real()->with('items')->whereIn('status', $ours)->whereHas('items', fn ($items) => $items->where('kind', 'physical'));

        foreach (['after' => '>', 'before' => '<', 'modified_after' => '>', 'modified_before' => '<'] as $name => $is) {
            if (($at = strtotime((string) $request->query($name))) !== false) {
                $query->where(str_starts_with($name, 'modified') ? 'updated_at' : 'created_at', $is, date('Y-m-d H:i:s', $at));
            }
        }

        if ($include = array_filter(array_map(intval(...), explode(',', implode(',', (array) $request->query('include')))))) {
            $query->whereIn('id', $include);
        }

        $total = (clone $query)->count();
        $found = $query->orderBy('id', $request->query('order') === 'asc' ? 'asc' : 'desc')->forPage($page, $per)->get();

        return response()->json($found->map(Woo::order(...))->values(), headers: ['X-WP-Total' => $total, 'X-WP-TotalPages' => (int) ceil($total / $per)]);
    }

    public function order(Request $request, string $version, int $id)
    {
        return $this->refused($request) ?? (($order = $this->find($id)) ? Woo::order($order) : $this->missing());
    }

    public function update(Request $request, string $version, int $id)
    {
        if ($refused = $this->refused($request)) {
            return $refused;
        }

        if (! $order = $this->find($id)) {
            return $this->missing();
        }

        $status = $request->input('status');

        if ($status === 'completed' && $order->status === 'paid') {
            $order->update(['status' => 'sent', 'sent_at' => now(), 'untold_since' => now()]);

            // With the number already in, there is nothing to wait for.
            if ($order->tracking) {
                Woo::tell($order);
            }
        } elseif ($status === 'processing' && $order->status === 'sent') {
            // The label was refunded.
            $order->update(['status' => 'paid', 'sent_at' => null, 'tracking' => null, 'untold_since' => null]);
        }

        return Woo::order($order);
    }

    public function notes(Request $request, string $version, int $id)
    {
        return $this->refused($request) ?? ($this->find($id) ? response()->json([]) : $this->missing());
    }

    public function note(Request $request, string $version, int $id)
    {
        if ($refused = $this->refused($request)) {
            return $refused;
        }

        if (! $order = $this->find($id)) {
            return $this->missing();
        }

        $note = mb_substr((string) $request->input('note'), 0, 2000);

        if ($tracking = Woo::tracking($note)) {
            $order->update(['tracking' => $tracking]);

            if ($order->status === 'sent') {
                Woo::tell($order);
            }
        }

        return response()->json(['id' => $order->id, 'author' => 'system', 'note' => $note, 'customer_note' => $request->boolean('customer_note'), 'date_created' => now()->utc()->format('Y-m-d\TH:i:s')], 201);
    }

    public function unknown()
    {
        return $this->error('rest_no_route', 'No route was found matching the URL and request method', 404);
    }

    private function find(int $id): ?Order
    {
        return Order::real()->with('items')->whereIn('status', array_keys(Woo::STATUSES))->whereHas('items', fn ($items) => $items->where('kind', 'physical'))->find($id);
    }

    private function missing()
    {
        return $this->error('woocommerce_rest_shop_order_invalid_id', 'Invalid ID.', 404);
    }

    private function refused(Request $request)
    {
        $limit = 'woo:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limit, 20)) {
            return $this->error('woocommerce_rest_too_many', 'Too many wrong keys.', 429);
        }

        $key = ShopKey::matching(
            (string) ($request->getUser() ?: $request->query('consumer_key')),
            (string) ($request->getPassword() ?: $request->query('consumer_secret')),
        );

        if (! $key) {
            RateLimiter::hit($limit, 600);

            return $this->error('woocommerce_rest_cannot_view', 'Sorry, you cannot list resources.', 401);
        }

        $key->update(['last_used_at' => now()]);
        // A number that never came must not leave a buyer untold.
        Order::where('status', 'sent')->where('untold_since', '<', now()->subMinutes(10))->get()->each(Woo::tell(...));

        return null;
    }

    private function error(string $code, string $message, int $status)
    {
        return response()->json(['code' => $code, 'message' => $message, 'data' => ['status' => $status]], $status);
    }
}
