<?php

use App\Services\Companion\OtherSites;
use App\Services\Notifier;
use App\Services\ThemePackage;
use App\Support\Search;
use App\Enums\Role;
use App\Http\Controllers\McpController;
use App\Http\Middleware\ConnectedSiteAuth;
use App\Http\Middleware\McpAuth;
use App\Models\Product;
use App\Models\User;
use App\Services\PayPal;
use App\Services\ProductSharing;
use App\Services\ContentSharing;
use App\Services\CourseSharing;
use App\Services\RemoteOrders;
use App\Models\Work;
use App\Services\OneSignIn;
use App\Services\RemoteUsers;
use App\Services\SiteConnector;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\Rule;

// An outside AI app, with one person's key.
Route::post('/mcp', McpController::class)->middleware(['throttle:240,1', McpAuth::class]);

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

    // Another site's companion. Off unless this site's owner allows it.
    Route::post('/companion', function (Request $request) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_run_companion, 403);
        $data = $request->validate([
            'tool' => ['required', 'string', 'max:40'], 'input' => ['present', 'array'], 'ref' => ['required', 'string', 'max:60'],
            'ask' => ['required', 'string', 'max:300'], 'approved' => ['boolean'],
        ]);

        // As sent: validation alone would keep only part of what is inside.
        return OtherSites::receive($from, $data['tool'], (array) (json_decode($request->getContent(), true)['input'] ?? []), $data['ref'], $data['ask'], (bool) ($data['approved'] ?? false));
    });

    // A theme lands as drafts: the owner here looks, then publishes it or throws it away.
    Route::post('/theme', function (Request $request, ThemePackage $package, Notifier $notifier) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);
        $data = $request->validate(['format' => ['required', 'in:cms-theme'], 'look' => ['required', 'array'], 'templates' => ['present', 'array', 'max:40']]);
        // Changes someone here is still working on are not written over.
        abort_if(\App\Models\DesignVersion::where('draft', true)->whereNotNull('user_id')->exists(), 409);
        $package->receive($from, $data);
        $notifier->send(User::where('role', Role::Owner)->get(), fn () => __('A theme arrived'),
            fn () => __(':site sent its theme. It waits as a draft under Settings, Appearance.', ['site' => $from->name]), url('/admin/settings?tab=appearance'));

        return ['received' => true];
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
            'media_mail' => ['boolean'], 'taxable' => ['boolean'], 'members' => ['boolean'], 'show_to_all' => ['boolean'], 'counted' => ['boolean'],
            'image' => ['nullable', 'array'], 'image.url' => ['required_with:image', 'string', 'max:500'], 'image.alt' => ['nullable', 'string', 'max:255'],
            'pictures' => ['array', 'max:20'], 'pictures.*.url' => ['required', 'string', 'max:500'], 'pictures.*.alt' => ['nullable', 'string', 'max:255'],
            'variants' => ['array', 'max:100'],
            'variants.*.id' => ['required', 'integer', 'min:1'],
            'variants.*.name' => ['required', 'string', 'max:150'],
            'variants.*.price' => $money, 'variants.*.weight' => $weight,
            'variants.*.sku' => ['nullable', 'string', 'max:100'], 'variants.*.counted' => ['boolean'],
            'also' => ['nullable', 'array', 'max:20'], 'also.*' => ['string', 'max:100'],
            'variants.*.digital' => ['boolean'], 'variants.*.file' => ['nullable', 'array'], 'variants.*.file.path' => ['required_with:variants.*.file', 'string', 'max:500'],
            'variants.*.file.key' => ['required_with:variants.*.file', 'alpha_dash', 'max:100'], 'variants.*.file.name' => ['required_with:variants.*.file', 'string', 'max:255'],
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

    $copy = [
        'id' => ['required', 'integer', 'min:1'],
        'title' => ['required', 'string', 'max:200'],
        'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/'],
        'excerpt' => ['nullable', 'string', 'max:500'],
        'body' => ['nullable', 'string', 'max:500000'],
        'translations' => ['nullable', 'array', 'max:40'],
        'members' => ['boolean'], 'certificate' => ['boolean'], 'approval' => ['boolean'],
        'months' => ['nullable', 'integer', 'min:1', 'max:600'],
        'price' => ['nullable', 'integer', 'min:0', 'max:100000000000'],
        'currency' => ['required', Rule::in(PayPal::CURRENCIES)],
        'keep_image' => ['boolean'],
        'image' => ['nullable', 'array'], 'image.url' => ['required_with:image', 'string', 'max:500'], 'image.alt' => ['nullable', 'string', 'max:255'],
    ];
    $file = fn (string $at) => [
        $at => ['nullable', 'array'], "$at.path" => ['required_with:'.$at, 'string', 'max:500'],
        "$at.key" => ['required_with:'.$at, 'alpha_dash', 'max:100'], "$at.name" => ['required_with:'.$at, 'string', 'max:255'],
    ];

    Route::post('/courses', function (Request $request, CourseSharing $sharing) use ($copy, $file) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);
        set_time_limit(900);

        // What passes validation is only part of each lesson and question, so all of it is read once it has.
        $request->validate($copy + [
            'in_order' => ['boolean'],
            'lessons' => ['array', 'max:500'],
            'lessons.*.id' => ['required', 'integer', 'min:1'],
            'lessons.*.title' => ['required', 'string', 'max:200'],
            'lessons.*.body' => ['nullable', 'string', 'max:500000'],
            'lessons.*.video_url' => ['nullable', 'url:http,https', 'max:500'],
            'lessons.*.published' => ['required', 'boolean'],
            'lessons.*.position' => ['required', 'integer', 'min:0'],
            'lessons.*.translations' => ['nullable', 'array', 'max:40'],
            'lessons.*.documents' => ['array', 'max:30'],
            ...$file('lessons.*.video'), ...$file('lessons.*.audio'), ...$file('lessons.*.documents.*'),
            'works' => ['array', 'max:200'],
            'works.*.id' => ['required', 'integer', 'min:1'],
            'works.*.lesson' => ['nullable', 'integer'],
            'works.*.kind' => ['required', Rule::in(Work::KINDS)],
            'works.*.title' => ['required', 'string', 'max:200'],
            'works.*.body' => ['nullable', 'string', 'max:500000'],
            'works.*.pass_mark' => ['required', 'integer', 'min:0', 'max:100'],
            'works.*.attempts' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'works.*.published' => ['required', 'boolean'],
            'works.*.position' => ['required', 'integer', 'min:0'],
            'works.*.translations' => ['nullable', 'array', 'max:40'],
            'works.*.questions' => ['nullable', 'array', 'max:100'],
            'works.*.questions.*.id' => ['required', 'alpha_num', 'max:20'],
            'works.*.questions.*.q' => ['required', 'string', 'max:1000'],
            'works.*.questions.*.type' => ['required', Rule::in(Work::QUESTIONS)],
            'works.*.questions.*.options' => ['array', 'max:20'], 'works.*.questions.*.options.*' => ['string', 'max:500'],
            'works.*.questions.*.right' => ['array', 'max:20'], 'works.*.questions.*.right.*' => ['integer', 'min:0'],
            'works.*.questions.*.answers' => ['array', 'max:20'], 'works.*.questions.*.answers.*' => ['string', 'max:500'],
            'wording' => ['array', 'max:40'], 'wording.*' => ['array', 'max:5000'], 'wording.*.*' => ['nullable', 'string', 'max:1000'],
        ]);

        return $sharing->receiveCourse($from, $request->json()->all());
    });

    Route::post('/programs', function (Request $request, CourseSharing $sharing) use ($copy) {
        $from = $request->attributes->get('connected_site');
        abort_unless($from->may_send_content, 403);

        $data = $request->validate($copy + [
            'payments' => ['nullable', 'integer', 'min:2', 'max:60'],
            'payment_amount' => ['nullable', 'integer', 'min:1', 'max:100000000000'],
            'courses' => ['array', 'max:100'], 'courses.*' => ['integer'],
            'requires' => ['nullable', 'integer'],
        ]);

        return $sharing->receiveProgram($from, $data);
    });

    Route::get('/orders', function (Request $request, RemoteOrders $orders) {
        abort_unless($request->attributes->get('connected_site')->may_see_orders, 403);

        return $orders->here(trim((string) $request->query('search')), max(1, (int) $request->query('page', 1)));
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
