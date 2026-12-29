<?php

namespace App\Services;

use App\Models\ConnectedSite;
use App\Models\Order;
use App\Support\Search;
use Throwable;

/** Seeing the orders on a connected site, and letting one see the orders here. Only looking. */
class RemoteOrders
{
    public const PER_PAGE = 25;

    public function __construct(private SiteConnector $connector) {}

    /** @return ?array{orders: array<int, array<string, mixed>>, last: int} null if the site will not say */
    public function list(ConnectedSite $site, string $search, int $page): ?array
    {
        try {
            $response = $this->connector->to($site)->timeout(15)->get('/api/orders', ['search' => $search, 'page' => $page]);

            return $response->successful() && is_array($response->json('orders'))
                ? ['orders' => array_filter($response->json('orders'), 'is_array'), 'last' => (int) $response->json('last')]
                : null;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @return array{orders: list<array<string, mixed>>, last: int} this site's own, newest first */
    public function here(string $search, int $page): array
    {
        $number = ltrim($search, '# ');

        $found = Order::with(['items', 'plan'])->when($search !== '', fn ($query) => $query->where(function ($query) use ($search, $number) {
            Search::orContains(Search::orContains($query, 'name', $search), 'email', $search);

            if (ctype_digit($number)) {
                $query->orWhere('old_number', $number);
            }

            if (ctype_digit($number) && $number > 1000) {
                $query->orWhere('id', (int) $number - 1000);
            }
        }))->orderByDesc('id')->paginate(self::PER_PAGE, page: $page);

        return [
            'orders' => collect($found->items())->map(fn (Order $order) => [
                'id' => $order->id, 'number' => $order->number(), 'date' => $order->created_at->toIso8601String(), 'name' => $order->name,
                'what' => $order->items->map(fn ($item) => $item->label())->implode(', '),
                'total' => $order->total, 'currency' => $order->currency, 'status' => $order->status,
                'parts' => $order->status === 'paid' && $order->plan && $order->plan->paid > 0 && $order->plan->status !== 'done' ? [$order->plan->paid, $order->plan->count] : null,
                'test' => $order->paypal_order !== null && ! $order->live,
            ])->all(),
            'last' => $found->lastPage(),
        ];
    }
}
