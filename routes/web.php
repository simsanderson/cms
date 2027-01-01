<?php

use App\Models\Ad;
use App\Http\Controllers\NewsletterController;
use App\Models\PushSubscription;
use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountPictureController;
use App\Http\Controllers\CourseController;
use App\Http\Controllers\EnrollController;
use App\Http\Controllers\EventController;
use App\Http\Controllers\BlogPagesController;
use App\Http\Controllers\SermonController;
use App\Http\Controllers\MembershipController;
use App\Http\Controllers\LibraryController;
use App\Http\Controllers\ProgramController;
use App\Http\Controllers\WorkController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\AppManifestController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\CartController;
use App\Http\Controllers\CertificateController;
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\FormController;
use App\Http\Controllers\InviteController;
use App\Http\Controllers\PageController;
use App\Http\Controllers\PrivateFileController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\RegisterController;
use App\Http\Controllers\SearchController;
use App\Services\OneSignIn;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Http\Controllers\SetupController;
use App\Http\Controllers\SharedFileController;
use App\Http\Controllers\WooConnectController;
use App\Http\Controllers\ShopController;
use App\Models\Page;
use App\Services\Languages;
use Illuminate\Support\Facades\Route;

// Ahead of everything, and without the session that browsers get.
Route::withoutMiddleware('web')->group(base_path('routes/woocommerce.php'));

// A shipping service asking the owner to let it in.
Route::middleware(['auth', 'can:owner'])->group(function () {
    Route::get('/wc-auth/v1/authorize', [WooConnectController::class, 'show']);
    Route::post('/wc-auth/v1/authorize', [WooConnectController::class, 'approve'])->middleware('throttle:10,1');
});

Route::get('/', [PageController::class, 'home']);

Route::get('/setup', [SetupController::class, 'show']);
Route::post('/setup', [SetupController::class, 'store']);

Route::get('/language/{code}', function (string $code) {
    abort_unless(isset(Languages::all()[$code]), 404);

    // Kept with the account too, so what is sent to them is in it.
    // Another site's link may change what this device shows, but not the account.
    if (request()->headers->get('sec-fetch-site') !== 'cross-site') {
        Auth::user()?->forceFill(['locale' => $code])->save();
    }

    return back()->withCookie(cookie()->forever('locale', $code));
});

// A member's own things; they have no admin.
Route::get('/account', [AccountController::class, 'show'])->middleware('auth');
Route::get('/book', [\App\Http\Controllers\AppointmentController::class, 'index']);
Route::get('/book/cancel/{token}', [\App\Http\Controllers\AppointmentController::class, 'cancelling']);
Route::post('/book/cancel/{token}', [\App\Http\Controllers\AppointmentController::class, 'cancel'])->middleware('throttle:10,1');
Route::get('/book/{slug}', [\App\Http\Controllers\AppointmentController::class, 'show']);
Route::post('/book/{slug}', [\App\Http\Controllers\AppointmentController::class, 'book'])->middleware('throttle:6,1');
Route::post('/order/{token}/gift', [\App\Http\Controllers\CheckoutController::class, 'gift'])->middleware('throttle:10,1');
Route::post('/shop/{slug}/review', [\App\Http\Controllers\ShopController::class, 'review'])->middleware(['auth', 'throttle:6,1']);
Route::post('/blog/{slug}/comment', [\App\Http\Controllers\CommunityController::class, 'comment'])->middleware('throttle:5,1');
Route::get('/member-directory', [\App\Http\Controllers\CommunityController::class, 'directory'])->middleware('auth');
Route::post('/account/listing', [\App\Http\Controllers\CommunityController::class, 'listing'])->middleware('auth');
Route::get('/account/data', [\App\Http\Controllers\CommunityController::class, 'download'])->middleware(['auth', 'throttle:6,1']);
Route::get('/account/removal', [\App\Http\Controllers\CommunityController::class, 'removal'])->middleware('auth');
Route::post('/account/removal', [\App\Http\Controllers\CommunityController::class, 'askRemoval'])->middleware(['auth', 'throttle:6,1']);
Route::get('/account/repeating/{entry}', [AccountController::class, 'repeating'])->middleware('auth')->whereNumber('entry');
Route::post('/account/repeating/{entry}', [AccountController::class, 'stopRepeating'])->middleware(['auth', 'throttle:10,1'])->whereNumber('entry');
Route::post('/account/picture', [AccountPictureController::class, 'store'])->middleware(['auth', 'throttle:10,1']);
Route::delete('/account/picture', [AccountPictureController::class, 'destroy'])->middleware('auth');

Route::get('/library', [LibraryController::class, 'index']);
Route::match(['get', 'post'], '/library/subscribe', [LibraryController::class, 'subscribe'])->middleware(['auth', 'throttle:10,1']);
Route::get('/library/subscribed', [LibraryController::class, 'subscribed'])->middleware(['auth', 'throttle:10,1']);
Route::get('/library/cancel', [LibraryController::class, 'confirm'])->middleware('auth');
Route::post('/library/cancel', [LibraryController::class, 'cancel'])->middleware(['auth', 'throttle:10,1']);
Route::get('/library/{slug}', [LibraryController::class, 'show']);
Route::post('/library/{slug}/watched', [LibraryController::class, 'watched'])->middleware(['auth', 'throttle:120,1']);
Route::post('/library/{slug}/mark', [LibraryController::class, 'mark'])->middleware(['auth', 'throttle:60,1']);
Route::get('/library/{slug}/still', [LibraryController::class, 'still']);
Route::get('/library/{slug}/file', [LibraryController::class, 'file']);
Route::get('/blogs', [BlogPagesController::class, 'index']);
Route::get('/blogs/follow/{token}', [BlogPagesController::class, 'link'])->middleware('throttle:30,1');
Route::post('/blogs/follow/{token}', [BlogPagesController::class, 'confirm'])->middleware('throttle:10,1');
Route::post('/blogs/follow/{token}/stop', [BlogPagesController::class, 'stop'])->middleware('throttle:10,1');
Route::get('/blogs/{slug}', [BlogPagesController::class, 'show']);
Route::post('/blogs/{slug}/follow', [BlogPagesController::class, 'follow'])->middleware('throttle:5,1');
Route::post('/blogs/{slug}/unfollow', [BlogPagesController::class, 'unfollow'])->middleware(['auth', 'throttle:10,1']);
Route::get('/blogs/{slug}/{entry}', [BlogPagesController::class, 'entry']);
Route::get('/sermons', [SermonController::class, 'index']);
Route::get('/sermons/feed', [SermonController::class, 'feed']);
Route::get('/sermons/{slug}', [SermonController::class, 'show']);
Route::get('/events', [EventController::class, 'index']);
Route::get('/events/signup/{token}', [EventController::class, 'leaving'])->middleware('throttle:30,1');
Route::post('/events/signup/{token}', [EventController::class, 'leave'])->middleware('throttle:10,1');
Route::get('/events/{slug}', [EventController::class, 'show']);
Route::post('/events/{slug}/signup', [EventController::class, 'signup'])->middleware('throttle:6,1');
Route::get('/events/{slug}/calendar', [EventController::class, 'calendar']);
Route::get('/membership', [MembershipController::class, 'index']);
Route::match(['get', 'post'], '/membership/{id}/join', [MembershipController::class, 'join'])->whereNumber('id')->middleware(['auth', 'throttle:20,1']);
Route::get('/programs', [ProgramController::class, 'index']);
Route::get('/programs/{slug}', [ProgramController::class, 'show']);
Route::get('/certificate/{code}', [CertificateController::class, 'show'])->where('code', '[A-Za-z0-9]+')->middleware('throttle:60,1');
Route::middleware([\App\Http\Middleware\AcademyOn::class, 'auth'])->group(function () {
    Route::get('/academy', [\App\Http\Controllers\AcademyController::class, 'index']);
    Route::get('/academy/grades', [\App\Http\Controllers\AcademyController::class, 'grades']);
    Route::get('/academy/transcript', [\App\Http\Controllers\AcademyController::class, 'transcript']);
    Route::get('/academy/account', [\App\Http\Controllers\AcademyController::class, 'account']);
    Route::post('/academy/account/pay', [\App\Http\Controllers\AcademyController::class, 'pay'])->middleware('throttle:20,1');
    Route::post('/academy/account/code', [\App\Http\Controllers\AcademyController::class, 'code'])->middleware('throttle:10,1');
    Route::post('/academy/{id}/register', [\App\Http\Controllers\AcademyController::class, 'register'])->whereNumber('id')->middleware('throttle:20,1');
    Route::post('/academy/{id}/drop', [\App\Http\Controllers\AcademyController::class, 'drop'])->whereNumber('id')->middleware('throttle:20,1');
});
Route::get('/courses', [CourseController::class, 'index']);
Route::get('/courses/{slug}', [CourseController::class, 'show']);
Route::match(['get', 'post'], '/courses/{slug}/apply', [EnrollController::class, 'applyCourse'])->middleware(['auth', 'throttle:10,1']);
Route::match(['get', 'post'], '/programs/{slug}/apply', [EnrollController::class, 'applyProgram'])->middleware(['auth', 'throttle:10,1']);
Route::match(['get', 'post'], '/courses/{slug}/enroll', [EnrollController::class, 'course'])->middleware(['auth', 'throttle:20,1']);
Route::match(['get', 'post'], '/programs/{slug}/enroll', [EnrollController::class, 'program'])->middleware(['auth', 'throttle:20,1']);
Route::get('/courses/{slug}/work/{work}', [WorkController::class, 'show'])->whereNumber('work');
Route::post('/courses/{slug}/work/{work}', [WorkController::class, 'store'])->whereNumber('work')->middleware(['auth', 'throttle:10,1']);
Route::get('/my-work/{submission}/file', [WorkController::class, 'file'])->middleware('auth');
Route::post('/courses/{slug}/questions', [\App\Http\Controllers\CourseQuestionController::class, 'store'])->middleware(['auth', 'throttle:10,1']);
Route::get('/courses/{slug}/{lesson}', [CourseController::class, 'lesson'])->whereNumber('lesson');
Route::post('/courses/{slug}/{lesson}/finished', [CourseController::class, 'finished'])->whereNumber('lesson')->middleware(['auth', 'throttle:60,1']);
Route::post('/courses/{slug}/{lesson}/watched', [CourseController::class, 'watched'])->whereNumber('lesson')->middleware(['auth', 'throttle:240,1']);
Route::post('/courses/{slug}/{lesson}/note', [CourseController::class, 'note'])->whereNumber('lesson')->middleware(['auth', 'throttle:60,1']);
Route::get('/courses/{slug}/{lesson}/file/{media}', [CourseController::class, 'file'])->whereNumber('lesson');

// A file for sale, fetched by a connected site it was sent to.
Route::get('/shared-file/{media}', SharedFileController::class)->middleware(['signed:relative', 'throttle:60,1'])->name('shared.file');

// A file kept for members.
Route::get('/private/{media}/{kind}', PrivateFileController::class)->whereIn('kind', ['file', 'thumb']);

Route::get('/sitemap.xml', \App\Http\Controllers\SitemapController::class)->middleware('throttle:30,1');
Route::get('/search', SearchController::class)->middleware('throttle:60,1');

Route::get('/blog', [BlogController::class, 'index']);
Route::get('/blog/section/{slug}', [BlogController::class, 'section']);
Route::get('/blog/by/{slug}', [BlogController::class, 'byline']);
Route::get('/blog/section/{slug}/feed', [BlogController::class, 'feed']);
Route::get('/feed', [BlogController::class, 'feed']);
Route::get('/newsletter', [NewsletterController::class, 'show']);
Route::post('/newsletter', [NewsletterController::class, 'ask'])->middleware('throttle:5,10');
Route::get('/newsletter/confirm', [NewsletterController::class, 'confirm']);
Route::post('/newsletter/confirm', [NewsletterController::class, 'join'])->middleware('throttle:10,10');
// An ad's link, counted on the way through.
Route::get('/ad/{ad}', function (Ad $ad) {
    abort_unless(Ad::running()->whereKey($ad->id)->exists(), 404);

    if (! auth()->user()?->can('staff')) {
        Ad::whereKey($ad->id)->toBase()->increment('clicks');
    }

    return redirect()->away($ad->url);
})->middleware('throttle:60,1');
Route::get('/blog/{slug}', [BlogController::class, 'show']);

Route::get('/shop', [ShopController::class, 'index']);
Route::get('/shop/{slug}', [ShopController::class, 'show']);

Route::get('/cart', [CartController::class, 'show']);
Route::post('/cart', [CartController::class, 'add'])->middleware('throttle:60,1');
Route::post('/cart/update', [CartController::class, 'update'])->middleware('throttle:60,1');
Route::get('/checkout', [CheckoutController::class, 'show']);
Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:checkout');
Route::get('/order/{token}', [CheckoutController::class, 'order'])->middleware('throttle:60,1');
// The link sent with an approval: signing in first, so they can pay.
Route::get('/order/{token}/open', fn (string $token) => redirect('/order/'.rawurlencode($token)))->middleware('auth');
Route::post('/order/{token}/code', [CheckoutController::class, 'code'])->middleware(['auth', 'throttle:10,1']);
Route::post('/order/{token}/pay', [CheckoutController::class, 'pay'])->middleware('throttle:checkout');
Route::get('/order/{token}/paid', [CheckoutController::class, 'paid'])->middleware('throttle:20,1');
Route::get('/order/{token}/plan', [CheckoutController::class, 'plan'])->middleware('throttle:20,1');
Route::get('/order/{token}/file/{item}', [CheckoutController::class, 'file'])->whereNumber('item')->middleware('throttle:60,1');

Route::get('/form/{slug}', [FormController::class, 'show']);
Route::post('/form/{slug}', [FormController::class, 'send'])->middleware('throttle:form');
Route::get('/form/{slug}/paid', [FormController::class, 'paid'])->middleware('throttle:20,1');
Route::get('/form/{slug}/cancelled', [FormController::class, 'cancelled']);

Route::get('/account/donations', [\App\Http\Controllers\DonationsController::class, 'mine'])->middleware('auth');

// Staff looking at the site as a visitor or member would; an empty choice goes back.
Route::post('/view-as', function (\Illuminate\Http\Request $request) {
    abort_unless($request->user()->can('content'), 403);
    $as = (string) $request->input('as');
    isset(\App\Support\ViewAs::options()[$as]) ? $request->session()->put('view_as', $as) : $request->session()->forget('view_as');

    return back();
})->middleware('auth');

// Signing in by a link sent to your email.
Route::middleware('guest')->group(function () {
    Route::post('/login/link', [\App\Http\Controllers\LinkSignInController::class, 'send'])->middleware('throttle:5,10');
    Route::get('/login/link/{token}', [\App\Http\Controllers\LinkSignInController::class, 'show'])->middleware('throttle:20,1');
    Route::post('/login/link/{token}', [\App\Http\Controllers\LinkSignInController::class, 'enter'])->middleware('throttle:10,1');
});

// The site's own sign-in page; it sends what is typed to the same place the admin's does.
Route::view('/login', 'login')->middleware('guest');

// Visitors making their own account, where the site allows it.
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisterController::class, 'show']);
    Route::post('/register', [RegisterController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/confirm/{user}', [RegisterController::class, 'confirm'])->middleware(['signed:relative', 'throttle:20,1'])->name('register.confirm');
    Route::post('/register/confirm/{user}', [RegisterController::class, 'confirmed'])->middleware(['signed:relative', 'throttle:10,1']);
});

// Someone staff let into a group, making their account.
Route::get('/invite/{user}', [InviteController::class, 'show'])->middleware(['signed:relative', 'throttle:20,1'])->name('invite.show');
Route::post('/invite/{user}', [InviteController::class, 'accept'])->middleware(['signed:relative', 'throttle:10,1']);

// Arriving from a connected site, with a pass it asked for in your name.
Route::get('/admin/enter/{ticket}', function (OneSignIn $signIn, string $ticket) {
    $found = $signIn->look($ticket);

    if (! $found) {
        return redirect('/admin/login')->with('status', __('That pass has run out. Press Open again.'));
    }

    // Asked first, so no one is signed in by merely following a link.
    return response()->view('confirm-action', [
        'heading' => __('Sign in as :name?', ['name' => $found['user']->name]),
        'lines' => [__('You were sent here by :site. Continue only if you have just pressed Open there yourself.', ['site' => $found['site']->name])],
        'action' => url('/admin/enter/'.$ticket),
        'button' => __('Continue'),
    ])->header('Referrer-Policy', 'no-referrer');
})->middleware('throttle:20,1');
Route::post('/admin/enter/{ticket}', function (Request $request, OneSignIn $signIn, string $ticket) {
    $found = $signIn->redeem($ticket);

    if (! $found) {
        return redirect('/admin/login');
    }

    ['user' => $user, 'site' => $site, 'remote' => $remote] = $found;
    // A site on an older version does not say who is asking; someone already in as that person stays in.
    if (Auth::id() === $user->id && ($remote === 0 || $signIn->linked($site, $remote, $user))) {
        return redirect('/admin');
    }

    // Someone else signed in here leaves nothing behind: not their session, nor their notices to this device.
    // Only this device, so they stay signed in elsewhere.
    if (Auth::check()) {
        if ($device = $request->session()->get('push_device')) {
            PushSubscription::where('endpoint_hash', $device)->delete();
        }

        Auth::logoutCurrentDevice();
        $request->session()->invalidate();
    }

    // The first time, that account over there has to be proven to be this one, with its password here.
    if (! $signIn->linked($site, $remote, $user)) {
        $request->session()->put('link_sign_in', [$site->id, $remote, $user->id]);

        return redirect('/admin/login')->with('status', $remote
            ? __('Sign in here once. After that, Open on :site signs you straight in.', ['site' => $site->name])
            : __('Sign in with your password. :site needs updating before Open can sign you straight in.', ['site' => $site->name]));
    }

    Auth::login($user);
    $request->session()->regenerate();

    return redirect('/admin');
})->middleware('throttle:20,1');

// Changing the address an account signs in with, proven by a link sent to the new one.
Route::get('/email/confirm/{user}', [EmailChangeController::class, 'show'])->middleware(['signed:relative', 'throttle:20,1'])->name('email.confirm');
Route::post('/email/confirm/{user}', [EmailChangeController::class, 'confirm'])->middleware(['signed:relative', 'throttle:10,1']);

// Installing as an app.
Route::get('/app-manifest', [AppManifestController::class, 'site']);
Route::get('/admin-manifest', [AppManifestController::class, 'admin']);
Route::view('/offline', 'offline');

Route::post('/push-subscription', [PushSubscriptionController::class, 'store']);
Route::delete('/push-subscription', [PushSubscriptionController::class, 'destroy']);

require __DIR__.'/admin.php';

// Last: any other single-word address is a page.
Route::get('/{slug}', [PageController::class, 'show'])
    ->where('slug', '(?!(?:'.implode('|', Page::RESERVED).')(?![a-z0-9-]))[a-z0-9-]+');
// Last of all: one sermon, where the site has given that section an address of its own.
Route::get('/{section}/{slug}', [SermonController::class, 'under'])
    ->where(['section' => '(?!(?:'.implode('|', Page::RESERVED).')(?![a-z0-9-]))[a-z0-9-]+', 'slug' => '[a-z0-9-]+']);
// Anything else is not found, but still knows who is asking.
// The API keeps its own answers, such as "that method is not allowed".
Route::fallback(fn () => abort(404))->where('fallbackPlaceholder', '(?!api(?:/|$)).*');
