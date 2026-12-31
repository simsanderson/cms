<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role;
use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Services\OneSignIn;
use App\Services\RemoteUsers;
use App\Services\SiteConnector;
use App\Support\Act;
use App\Support\Field;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Throwable;

class ConnectedSitesController extends ListController
{
    protected array $searchable = ['name'];

    protected array $sortable = ['name'];

    protected function title(): string
    {
        return __('Connected sites');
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
            Act::go(__('Open'), "$url/open", true),
            $owner || auth()->user()->can('users') ? Act::go(__('Users'), "$url/users") : null,
            auth()->user()->can('users') ? Act::go(__('Orders'), "$url/orders") : null,
            Act::send(__('Check'), "$url/check"),
            $owner ? Act::form(__('Edit'), $url, [
                Field::make('name', __('Name')),
                Field::make('may_sign_in', __('People from that site may sign in here without a password. Only allow a site you run: whoever controls it can get into staff accounts here.'), 'toggle'),
                Field::make('may_send_content', __('That site may send pages, posts, products, courses and programs here. They can also replace the copies it sent before.'), 'toggle'),
                Field::make('may_manage_users', __('That site may see the accounts here and add new ones, staff included.'), 'toggle'),
                Field::make('may_see_orders', __('That site may see the orders here, with the names of who placed them.'), 'toggle'),
                Field::make('may_run_companion', __('That site’s companion may read and change this site’s content, look and own code. Code it writes runs here without a yes from this site, so only allow a site you run: whoever controls it controls this one too.'), 'toggle'),
                Field::make('circles', __('Circles'), 'multiselect', Circle::orderBy('name')->pluck('name', 'id')->all()),
            ], ['name' => $site->name, 'may_sign_in' => (bool) $site->may_sign_in, 'may_send_content' => (bool) $site->may_send_content, 'may_manage_users' => (bool) $site->may_manage_users, 'may_see_orders' => (bool) $site->may_see_orders, 'may_run_companion' => (bool) $site->may_run_companion, 'circles' => $site->circles->pluck('id')->map(strval(...))->all()], 'put') : null,
            $owner ? Act::delete($url, __('Disconnect :name?', ['name' => $site->name]), __('Disconnect')) : null,
        ];
    }

    /** Who has an account on that site, if it lets this one see. */
    public function users(Request $request, int $id, RemoteUsers $remote)
    {
        $site = $request->user()->reachableSites()->findOrFail($id);
        $search = trim((string) $request->query('search'));
        $page = max(1, (int) $request->query('page', 1));
        $found = $remote->list($site, $search, $page);

        if (! $found) {
            Notice::error(__('Could not get the accounts'), __('That site has to allow this one to see them: Connected Sites, Edit.'));

            return redirect('/admin/connected-sites');
        }

        return Inertia::render('list', [
            'title' => __('Users on :name', ['name' => $site->name]),
            'columns' => collect(['name' => __('Name'), 'email' => __('Email'), 'role' => __('Role'), 'status' => __('Status')])
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label, 'sortable' => false])->values(),
            'rows' => collect($found['users'])->filter(fn ($user) => is_array($user))->map(fn (array $user) => array_filter($user, 'is_scalar'))->map(fn (array $user) => [
                'id' => (int) ($user['id'] ?? 0),
                'cells' => [
                    'name' => (string) ($user['name'] ?? ''), 'email' => (string) ($user['email'] ?? ''),
                    'role' => Role::tryFrom((string) ($user['role'] ?? ''))?->label(),
                    'status' => empty($user['waiting']) ? __('Active') : __('Waiting'),
                ],
                'actions' => [],
            ]),
            'headerActions' => [Act::go(__('Open that site'), "/admin/connected-sites/{$site->id}/open", true)],
            'searchable' => true, 'search' => $search, 'sort' => '', 'direction' => 'asc',
            'page' => $page, 'lastPage' => max(1, $found['last']),
        ]);
    }

    /** Goes to that site, signed in if it allows that. */
    public function open(Request $request, int $id, OneSignIn $signIn)
    {
        $site = $request->user()->reachableSites()->findOrFail($id);

        return redirect()->away($signIn->address($site, $request->user()))->header('Referrer-Policy', 'no-referrer');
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
            'may_sign_in' => ['boolean'],
            'may_send_content' => ['boolean'],
            'may_manage_users' => ['boolean'],
            'may_see_orders' => ['boolean'],
            'may_run_companion' => ['boolean'],
            'circles' => ['array'], 'circles.*' => ['integer', 'exists:circles,id'],
        ]);

        $site->update(['name' => $data['name'], 'may_sign_in' => (bool) ($data['may_sign_in'] ?? false),
            'may_send_content' => (bool) ($data['may_send_content'] ?? false), 'may_manage_users' => (bool) ($data['may_manage_users'] ?? false),
            'may_see_orders' => (bool) ($data['may_see_orders'] ?? false), 'may_run_companion' => (bool) ($data['may_run_companion'] ?? false)]);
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

    protected function about(): ?string
    {
        return __('Your other sites that this one works with.');
    }
}
