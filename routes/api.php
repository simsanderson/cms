<?php

use App\Support\Search;
use App\Enums\Role;
use App\Http\Middleware\ConnectedSiteAuth;
use App\Models\Product;
use App\Models\User;
use App\Services\PayPal;
use App\Services\ProductSharing;
use App\Services\ContentSharing;
use App\Services\OneSignIn;
use App\Services\RemoteUsers;
use App\Services\SiteConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

Route::post('/connect', function (Request $request, SiteConnector $connector) {
    $data = $request->validate([
        'code' => ['required', 'string', 'max:100'],
        'name' => ['required', 'string', 'max:120'],
        'url' => ['required', 'url', 'max:255'],
        'token' => ['required', 'string', 'size:64'],
    ]);

    try {
        $token = $connector->accept($data['code'], $data['name'], $data['url'], $data['token']);
    } catch (InvalidArgumentException $e) {
        abort(422, $e->getMessage());
    }

    abort_if($token === null, 403);

    return ['name' => config('app.name'), 'token' => $token];
})->middleware('throttle:10,1');

Route::middleware([ConnectedSiteAuth::class, 'throttle:120,1'])->group(function () {
    Route::post('/sign-in', function (Request $request, OneSignIn $signIn) {
        $data = $request->validate(['email' => ['required', 'email', 'max:255'], 'role' => ['required', Rule::enum(Role::class)], 'id' => ['sometimes', 'integer', 'min:1']]);
        $url = $signIn->issue($request->attributes->get('connected_site'), $data['email'], Role::from($data['role']), (int) ($data['id'] ?? 0));
        abort_if($url === null, 403);

        return ['url' => $url];
    });

    Route::post('/content', function (Request $request, ContentSharing $sharing) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);

        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ContentSharing::KINDS))],
            'id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'body' => ['nullable', 'string', 'max:500000'],
            'blocks' => ['nullable', 'array', 'max:200'],
            'translations.*.blocks' => ['nullable', 'array', 'max:2000'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'members' => ['sometimes', 'boolean'],
            'keep_image' => ['sometimes', 'boolean'],
            'image' => ['nullable', 'string', 'max:500'],
            'image_alt' => ['nullable', 'string', 'max:255'],
            'translations' => ['nullable', 'array', 'max:40'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:500000'],
            'translations.*.behind' => ['boolean'],
        ]);

        return ['id' => $sharing->receive($from, $data)->id];
    });

    Route::post('/products', function (Request $request, ProductSharing $sharing) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);
        $money = ['nullable', 'integer', 'min:0', 'max:100000000000'];
        $weight = ['nullable', 'numeric', 'min:0', 'max:1120'];

        $data = $request->validate([
            'id' => ['required', 'integer', 'min:1'],
            'title' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
            'category' => ['nullable', 'string', 'max:100'],
            'excerpt' => ['nullable', 'string', 'max:500'],
            'body' => ['nullable', 'string', 'max:100000'],
            'translations' => ['nullable', 'array', 'max:40'],
            'translations.*.title' => ['nullable', 'string', 'max:200'],
            'translations.*.excerpt' => ['nullable', 'string', 'max:500'],
            'translations.*.body' => ['nullable', 'string', 'max:100000'],
            'published' => ['boolean'],
            'wording' => ['array', 'max:40'], 'wording.*' => ['array', 'max:200'], 'wording.*.*' => ['nullable', 'string', 'max:1000'],
            'kind' => ['required', Rule::in(Product::KINDS)],
            'currency' => ['required', Rule::in(PayPal::CURRENCIES)],
            'price' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'was_price' => $money,
            'sku' => ['nullable', 'string', 'max:100'],
            'weight' => $weight,
            'media_mail' => ['boolean'], 'taxable' => ['boolean'], 'members' => ['boolean'], 'counted' => ['boolean'],
            'image' => ['nullable', 'array'], 'image.url' => ['required_with:image', 'string', 'max:500'], 'image.alt' => ['nullable', 'string', 'max:255'],
            'pictures' => ['array', 'max:20'], 'pictures.*.url' => ['required', 'string', 'max:500'], 'pictures.*.alt' => ['nullable', 'string', 'max:255'],
            'variants' => ['array', 'max:100'],
            'variants.*.id' => ['required', 'integer', 'min:1'],
            'variants.*.name' => ['required', 'string', 'max:150'],
            'variants.*.price' => $money, 'variants.*.weight' => $weight,
            'variants.*.sku' => ['nullable', 'string', 'max:100'], 'variants.*.counted' => ['boolean'],
            'file' => ['nullable', 'array'], 'file.path' => ['required_with:file', 'string', 'max:500'],
            'file.key' => ['required_with:file', 'alpha_dash', 'max:100'], 'file.name' => ['required_with:file', 'string', 'max:255'],
        ]);

        return ['id' => $sharing->receive($from, $data)->id, 'missing' => $sharing->missing()];
    });

    Route::post('/products/withdraw', function (Request $request, ProductSharing $sharing) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);
        $sharing->withdrawn($from, (int) $request->validate(['id' => ['required', 'integer', 'min:1']])['id']);

        return ['ok' => true];
    });

    Route::get('/users', function (Request $request) {
        abort_unless($request->attributes->get('connected_site')->may_manage_users, 403);
        $search = trim((string) $request->query('search'));

        $page = User::when($search !== '', fn ($query) => $query->where(fn ($query) => $query
            ->tap(fn ($query) => Search::orContains(Search::orContains($query, 'name', $search), 'email', $search))))
            ->orderBy('name')->paginate(RemoteUsers::PER_PAGE);

        return [
            'users' => collect($page->items())->map(fn (User $user) => [
                'id' => $user->id, 'name' => $user->name, 'email' => $user->email,
                'role' => $user->role->value, 'waiting' => (bool) $user->pending,
            ]),
            'last' => $page->lastPage(),
        ];
    });

    Route::post('/users', function (Request $request, RemoteUsers $users) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_manage_users, 403);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:255'],
            // Never an owner.
            'role' => ['required', Rule::enum(Role::class)->except([Role::Owner])],
        ]);

        return ['status' => $users->receive($from, $data['name'], $data['email'], Role::from($data['role']))];
    });

    Route::get('/site', fn () => ['name' => config('app.name'), 'url' => config('app.url')]);
});
