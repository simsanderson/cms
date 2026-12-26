<?php

namespace App\Http\Controllers\Admin;

use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Services\SiteConnector;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Throwable;

class ConnectedSitesController extends ListController
{
    protected array $searchable = ['name'];

    protected array $sortable = ['name'];

    protected function title(): string
    {
        return __('Connected Sites');
    }

    // A person sees only the sites they were granted.
    protected function query(Request $request): Builder
    {
        return $request->user()->reachableSites()->with('circles');
    }

    protected function columns(): array
    {
        return ['name' => __('Name'), 'url' => __('Address'), 'circles' => __('Circles'), 'seen' => __('Last contact')];
    }

    protected function cells(Model $site): array
    {
        return [
            'name' => $site->name, 'url' => $site->url,
            'circles' => $site->circles->pluck('name')->all(), 'seen' => $site->last_seen_at?->diffForHumans(),
        ];
    }

    protected function headerActions(): array
    {
        if (! auth()->user()->can('owner')) {
            return [];
        }

        return [
            Act::send(__('Show a connection code'), '/admin/connected-sites/code'),
            Act::form(__('Connect a site'), '/admin/connected-sites', [
                Field::make('url', __('Site address'), 'url'),
                Field::make('code', __('Connection code from that site')),
            ], ['url' => 'https://', 'code' => '']),
        ];
    }

    protected function actions(Model $site): array
    {
        $owner = auth()->user()->can('owner');
        $url = "/admin/connected-sites/{$site->id}";

        return [
            Act::go(__('Open'), $site->url.'/admin', true),
            Act::send(__('Check'), "$url/check"),
            $owner ? Act::form(__('Edit'), $url, [
                Field::make('name', __('Name')),
                Field::make('circles', __('Circles'), 'multiselect', Circle::orderBy('name')->pluck('name', 'id')->all()),
            ], ['name' => $site->name, 'circles' => $site->circles->pluck('id')->map(strval(...))->all()], 'put') : null,
            $owner ? Act::delete($url, __('Disconnect :name?', ['name' => $site->name]), __('Disconnect')) : null,
        ];
    }

    public function code(SiteConnector $connector)
    {
        Notice::stay(
            __('Connection code: :code', ['code' => $connector->issueCode()]),
            __('Enter it on the other site. It works once, for :minutes minutes.', ['minutes' => SiteConnector::CODE_MINUTES]),
        );

        return back();
    }

    public function store(Request $request, SiteConnector $connector)
    {
        $data = $request->validate(['url' => ['required', 'url'], 'code' => ['required', 'string']]);

        try {
            Notice::success(__('Connected to :name', ['name' => $connector->connect($data['url'], $data['code'])->name]));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('Could not connect'), $e->getMessage());
        }

        return back();
    }

    public function check(Request $request, int $id, SiteConnector $connector)
    {
        $site = $request->user()->reachableSites()->findOrFail($id);

        $connector->check($site)
            ? Notice::success(__(':name answered', ['name' => $site->name]))
            : Notice::error(__(':name did not answer', ['name' => $site->name]));

        return back();
    }

    public function update(Request $request, ConnectedSite $site)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'circles' => ['array'], 'circles.*' => ['integer', 'exists:circles,id'],
        ]);

        $site->update(['name' => $data['name']]);
        $site->circles()->sync($data['circles'] ?? []);
        Notice::success(__('Saved'));

        return back();
    }

    public function destroy(ConnectedSite $site)
    {
        $site->delete();
        Notice::success(__('Deleted'));

        return back();
    }
}
