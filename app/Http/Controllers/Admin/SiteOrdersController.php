<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ConnectedSite;
use App\Models\Order;
use App\Services\RemoteOrders;
use App\Support\Act;
use App\Support\Money;
use App\Support\Notice;
use Illuminate\Http\Request;
use Inertia\Inertia;

/** Orders on other sites: one site's, page by page, or the newest of all of them together. */
class SiteOrdersController extends Controller
{
    public function all(Request $request, RemoteOrders $remote)
    {
        $search = trim((string) $request->query('search'));
        $rows = collect($remote->here($search, 1)['orders'])->map(fn (array $order) => $this->row($order, null));
        $silent = [];

        foreach ($request->user()->reachableSites()->orderBy('name')->get() as $site) {
            $found = $remote->list($site, $search, 1);

            if (! $found) {
                $silent[] = $site->name;

                continue;
            }

            $rows = $rows->merge(collect($found['orders'])->map(fn (array $order) => $this->row($order, $site)));
        }

        if ($silent) {
            Notice::stay(__('Some sites are not shown'), __(':names did not answer, or does not allow this site to see its orders.', ['names' => implode(', ', $silent)]));
        }

        return $this->page(__('Orders on all sites'), $rows->sortByDesc('at')->values()->all(), $search, 1, 1);
    }

    public function one(Request $request, int $id, RemoteOrders $remote)
    {
        $site = $request->user()->reachableSites()->findOrFail($id);
        $search = trim((string) $request->query('search'));
        $page = max(1, (int) $request->query('page', 1));
        $found = $remote->list($site, $search, $page);

        if (! $found) {
            Notice::error(__('Could not get the orders'), __('That site has to allow this one to see them: Connected Sites, Edit.'));

            return redirect('/admin/connected-sites');
        }

        return $this->page(__('Orders on :name', ['name' => $site->name]), collect($found['orders'])->map(fn (array $order) => $this->row($order, $site))->all(),
            $search, $page, max(1, $found['last']));
    }

    /** One order as a row. What another site says is read as text and nothing more. */
    private function row(array $order, ?ConnectedSite $site): array
    {
        $parts = is_array($order['parts'] ?? null) ? array_filter($order['parts'], 'is_scalar') : null;
        $order = array_filter($order, 'is_scalar');
        $status = $parts
            ? __(':paid of :count payments made', ['paid' => (int) ($parts[0] ?? 0), 'count' => (int) ($parts[1] ?? 0)])
            : (new Order(['status' => (string) ($order['status'] ?? '')]))->setRelation('plan', null)->statusLabel();
        $at = strtotime((string) ($order['date'] ?? '')) ?: 0;
        $currency = preg_match('/^[A-Z]{3}$/', (string) ($order['currency'] ?? '')) ? $order['currency'] : Money::currency();

        return [
            'at' => $at,
            'id' => ($site?->id ?? 0).'-'.(int) ($order['id'] ?? 0),
            'cells' => [
                'site' => $site?->name ?? __('This site'), 'number' => (string) (int) ($order['number'] ?? 0),
                'date' => $at ? now()->setTimestamp($at)->translatedFormat('j M Y') : '',
                'name' => trim((string) ($order['name'] ?? '')), 'what' => mb_substr((string) ($order['what'] ?? ''), 0, 200),
                'total' => Money::show((int) ($order['total'] ?? 0), $currency), 'status' => $status.(empty($order['test']) ? '' : ' · '.__('Test')),
            ],
            'actions' => [$site
                ? Act::go(__('Open that site'), "/admin/connected-sites/{$site->id}/open", true)
                : Act::go(__('Open'), '/admin/orders/'.(int) ($order['id'] ?? 0))],
        ];
    }

    private function page(string $title, array $rows, string $search, int $page, int $last)
    {
        return Inertia::render('list', [
            'title' => $title,
            'columns' => collect(['site' => __('Site'), 'number' => __('Order'), 'date' => __('Date'), 'name' => __('Name'), 'what' => __('Bought'), 'total' => __('Total'), 'status' => __('Status')])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => false])->values(),
            'rows' => $rows,
            'headerActions' => [Act::go(__('Only this site'), '/admin/orders')],
            'searchable' => true, 'search' => $search, 'sort' => '', 'direction' => 'desc', 'page' => $page, 'lastPage' => $last,
        ]);
    }
}
