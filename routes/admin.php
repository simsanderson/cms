<?php

use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AnnouncementsController;
use App\Http\Controllers\Admin\CertificatesController;
use App\Http\Controllers\Admin\CirclesController;
use App\Http\Controllers\Admin\ConnectedSitesController;
use App\Http\Controllers\Admin\DiscountsController;
use App\Http\Controllers\Admin\FormsController;
use App\Http\Controllers\Admin\GroupsController;
use App\Http\Controllers\Admin\MediaController;
use App\Http\Controllers\Admin\MemberLevelsController;
use App\Http\Controllers\Admin\MenusController;
use App\Http\Controllers\Admin\OrdersController;
use App\Http\Controllers\Admin\PaymentPlansController;
use App\Http\Controllers\Admin\EventsController;
use App\Http\Controllers\Admin\BlogsController;
use App\Http\Controllers\Admin\EntriesController;
use App\Http\Controllers\Admin\SermonsController;
use App\Http\Controllers\Admin\SiteOrdersController;
use App\Http\Controllers\Admin\SubscriptionsController;
use App\Http\Controllers\Admin\VideosController;
use App\Http\Controllers\Admin\PagesController;
use App\Http\Controllers\Admin\PeopleController;
use App\Http\Controllers\Admin\PicturesController;
use App\Http\Controllers\Admin\PostsController;
use App\Http\Controllers\Admin\CoursesController;
use App\Http\Controllers\Admin\LessonsController;
use App\Http\Controllers\Admin\MarkingController;
use App\Http\Controllers\Admin\ClassesController;
use App\Http\Controllers\Admin\TermsController;
use App\Http\Controllers\Admin\QuestionsController;
use App\Http\Controllers\Admin\ApplicationsController;
use App\Http\Controllers\Admin\EnrollmentsController;
use App\Http\Controllers\Admin\AdsController;
use App\Http\Controllers\Admin\AiChangesController;
use App\Http\Controllers\Admin\CompanionController;
use App\Http\Controllers\Admin\HistoryController;
use App\Http\Controllers\Admin\NewsletterSetupController;
use App\Http\Controllers\Admin\NewslettersController;
use App\Http\Controllers\Admin\BylinesController;
use App\Http\Controllers\Admin\SectionsController;
use App\Http\Controllers\Admin\ProductsController;
use App\Http\Controllers\Admin\ProgramsController;
use App\Http\Controllers\Admin\SavedBlocksController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\DesignController;
use App\Http\Controllers\Admin\TemplatesController;
use App\Http\Controllers\Admin\ThemeShareController;
use App\Http\Controllers\Admin\TranslationsController;
use App\Http\Controllers\Admin\UsersController;
use App\Http\Controllers\Admin\WorksController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

// Sign-in, password reset and two-step addresses (also under /admin) come from Fortify.
// Anyone signed in has a password, two-step sign-in and notices of their own, members too.
// A draft shown to whoever was given its link, for two weeks.
Route::get('/admin/shared/pages/{id}', [PagesController::class, 'preview'])->middleware(['signed', 'throttle:60,1'])->whereNumber('id')->name('preview.pages');
Route::get('/admin/shared/posts/{id}', [PostsController::class, 'preview'])->middleware(['signed', 'throttle:60,1'])->whereNumber('id')->name('preview.posts');

Route::prefix('admin')->middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'show']);
    Route::put('/profile/notices', [ProfileController::class, 'notices']);
    Route::post('/profile/ai-keys', [ProfileController::class, 'makeKey'])->middleware('throttle:10,1');
    Route::delete('/profile/ai-keys/{id}', [ProfileController::class, 'revokeKey'])->whereNumber('id');
});

Route::prefix('admin')->middleware(['auth', 'can:staff'])->group(function () {
    Route::post('/editing', \App\Http\Controllers\Admin\EditingController::class)->middleware('throttle:120,1');
    Route::get('/search', [\App\Http\Controllers\Admin\FindController::class, 'search'])->middleware('throttle:240,1');
    Route::get('/links', [\App\Http\Controllers\Admin\FindController::class, 'links'])->middleware('throttle:240,1');
    Route::get('/', \App\Http\Controllers\Admin\DashboardController::class)->name('dashboard');
    Route::get('/settings', [SettingsController::class, 'index']);
    Route::post('/settings/test-notification', [SettingsController::class, 'testNotification']);
    Route::middleware('can:users')->group(function () {
        Route::get('/design/preview', [DesignController::class, 'preview']);
        Route::get('/design/preview/stop', [DesignController::class, 'stop']);
        Route::post('/design/history/{version}', [DesignController::class, 'restore']);
        Route::post('/templates/options', [TemplatesController::class, 'options']);
        Route::get('/templates/{type}/preview', [TemplatesController::class, 'preview']);
        Route::delete('/templates/{type}/draft', [TemplatesController::class, 'discardDraft']);
        Route::post('/templates/{type}/publish', [TemplatesController::class, 'publish']);
        Route::get('/templates/{type}/builder', [TemplatesController::class, 'builder']);
        Route::put('/templates/{type}/blocks', [TemplatesController::class, 'save']);
        Route::delete('/templates/{type}', [TemplatesController::class, 'reset']);
        Route::post('/settings/accounts', [SettingsController::class, 'saveAccounts']);
        Route::post('/settings/certificate', [SettingsController::class, 'saveCertificate']);
        Route::post('/settings/library', [SettingsController::class, 'saveLibrary']);
        Route::post('/settings/sermons', [SettingsController::class, 'saveSermons']);
        Route::post('/settings/academy', [SettingsController::class, 'saveAcademy']);
        Route::post('/settings/store', [SettingsController::class, 'saveStore']);
        Route::post('/settings/told', [SettingsController::class, 'saveTold']);
        Route::post('/settings/redirects', [SettingsController::class, 'saveRedirects']);
        Route::post('/settings/languages', [SettingsController::class, 'addLanguage']);
        Route::put('/settings/languages/site', [SettingsController::class, 'siteLanguage']);
        Route::delete('/settings/languages/{code}', [SettingsController::class, 'removeLanguage']);
    });
    Route::middleware('can:owner')->group(function () {
        Route::get('/pictures/options', [PicturesController::class, 'options']);
        Route::post('/pictures', [PicturesController::class, 'make'])->middleware('throttle:30,1');
        Route::get('/pictures/{id}', [PicturesController::class, 'show'])->whereUuid('id');
        Route::post('/pictures/{id}/keep', [PicturesController::class, 'keep'])->whereUuid('id');
    });

    Route::get('/companion', [CompanionController::class, 'index'])->middleware('can:owner');
    // It can change the whole site, so it asks for two-step sign-in.
    Route::middleware('can:owner-sites')->group(function () {
        Route::post('/companion', [CompanionController::class, 'say']);
        Route::post('/companion/model', [CompanionController::class, 'model']);
        Route::post('/companion/custom', [CompanionController::class, 'custom']);
        Route::post('/companion/{id}/step', [CompanionController::class, 'step']);
        Route::post('/companion/{id}/decide', [CompanionController::class, 'decide']);
        Route::delete('/companion/{id}', [CompanionController::class, 'destroy']);
    });

    Route::middleware('can:owner')->group(function () {
        Route::get('/ai-changes', [AiChangesController::class, 'index']);
        Route::get('/ai-changes/{id}', [AiChangesController::class, 'show']);
        Route::post('/ai-changes/{id}/undo', [AiChangesController::class, 'undo']);
        Route::post('/settings/newsletter/key', [NewsletterSetupController::class, 'key']);
        Route::get('/settings/newsletter/connect', [NewsletterSetupController::class, 'connect']);
        Route::get('/settings/newsletter/connected', [NewsletterSetupController::class, 'connected']);
        Route::post('/settings/newsletter/choose', [NewsletterSetupController::class, 'choose']);
        Route::post('/settings/newsletter/disconnect', [NewsletterSetupController::class, 'disconnect']);
        Route::post('/settings/ads', [SettingsController::class, 'saveAds']);
        Route::post('/settings/backup/{what}', [\App\Http\Controllers\Admin\BackupController::class, 'ask'])->whereIn('what', ['database', 'files'])->middleware('throttle:6,1');
        Route::get('/settings/backup/{what}', [\App\Http\Controllers\Admin\BackupController::class, 'download'])->whereIn('what', ['database', 'files'])->middleware('signed')->name('backup.download');
        Route::post('/checklist/hide', function () {
            \App\Models\Setting::saveGroup('checklist', ['hidden' => true] + \App\Models\Setting::group('checklist'));

            return back();
        });
        Route::post('/settings/starter', [DesignController::class, 'starter']);
        Route::get('/settings/theme/export', [ThemeShareController::class, 'export']);
        Route::post('/settings/theme/import', [ThemeShareController::class, 'import']);
        Route::post('/settings/theme/publish', [ThemeShareController::class, 'publish']);
        Route::delete('/settings/theme/drafts', [ThemeShareController::class, 'discard']);
        Route::post('/settings/theme/send', [ThemeShareController::class, 'send'])->middleware('can:sites');
        Route::post('/settings/look', [DesignController::class, 'save']);
        Route::delete('/settings/look/draft', [DesignController::class, 'discard']);
        Route::post('/settings/name', [SettingsController::class, 'saveName']);
        Route::post('/settings/statistics', [SettingsController::class, 'saveStatistics']);
        Route::post('/settings/cookies', [SettingsController::class, 'saveCookies']);
        Route::post('/settings/community', [SettingsController::class, 'saveCommunity']);
        Route::post('/settings/reminders', [SettingsController::class, 'saveReminders']);
        Route::post('/settings/icon', [SettingsController::class, 'saveIcon']);
        Route::delete('/settings/icon', [SettingsController::class, 'removeIcon']);
        Route::post('/settings/mail', [SettingsController::class, 'saveMail']);
        Route::post('/settings/copy', [SettingsController::class, 'copy']);
        Route::post('/settings/migration', [\App\Http\Controllers\Admin\MigrationController::class, 'start']);
        Route::post('/settings/migration/upload', [\App\Http\Controllers\Admin\MigrationController::class, 'upload']);
        Route::post('/settings/mail/test', [SettingsController::class, 'testMail']);
        Route::post('/settings/paypal', [SettingsController::class, 'savePayPal']);
        Route::post('/settings/paypal/check', [SettingsController::class, 'checkPayPal']);
        Route::post('/settings/shop-keys', [SettingsController::class, 'makeShopKey']);
        Route::delete('/settings/shop-keys/{id}', [SettingsController::class, 'removeShopKey']);
        Route::post('/settings/usps', [SettingsController::class, 'saveUsps']);
        Route::post('/settings/tax-files', [SettingsController::class, 'fetchTax']);
        Route::delete('/settings/tax-files/{state}', [SettingsController::class, 'forgetTax']);
        Route::post('/settings/usps/check', [SettingsController::class, 'checkUsps']);
        Route::post('/settings/translator', [SettingsController::class, 'translator']);
        Route::post('/settings/github', [SettingsController::class, 'github']);
        Route::delete('/settings/github', [SettingsController::class, 'forgetGithub']);
        Route::post('/settings/updates/check', [SettingsController::class, 'checkUpdates']);
        Route::post('/settings/updates/install', [SettingsController::class, 'update']);
    });

    Route::middleware('can:orders')->group(function () {
        Route::get('/orders', [OrdersController::class, 'index']);
        Route::get('/orders/all', [SiteOrdersController::class, 'all'])->middleware('can:sites');
        Route::get('/connected-sites/{id}/orders', [SiteOrdersController::class, 'one'])->whereNumber('id')->middleware('can:sites');
        Route::get('/orders/pirate-ship', [OrdersController::class, 'spreadsheet']);
        Route::post('/orders/tracking', [OrdersController::class, 'tracking']);
        Route::get('/orders/{id}', [OrdersController::class, 'show']);
        Route::post('/orders/{id}/send', [OrdersController::class, 'send']);
        Route::post('/orders/{id}/cancel', [OrdersController::class, 'cancel']);
        Route::post('/orders/{id}/check', [OrdersController::class, 'check']);
        Route::post('/orders/{id}/refund', [OrdersController::class, 'refund'])->middleware(['can:users', 'throttle:10,1']);
        Route::delete('/orders/{id}', [OrdersController::class, 'destroy']);
    });
    Route::middleware('can:store')->group(function () {
        Route::post('/products/{id}/copy', [ProductsController::class, 'copy'])->whereNumber('id');
        Route::post('/products/front', [ProductsController::class, 'front']);
        Route::post('/products/send-all', [ProductsController::class, 'sendAll'])->middleware('can:sites');
        Route::post('/products/{id}/send', [ProductsController::class, 'send'])->middleware('can:sites');
        Route::get('/gift-cards', [\App\Http\Controllers\Admin\GiftCardsController::class, 'index']);
        Route::post('/gift-cards', [\App\Http\Controllers\Admin\GiftCardsController::class, 'store']);
        Route::post('/gift-cards/{id}', [\App\Http\Controllers\Admin\GiftCardsController::class, 'turn'])->whereNumber('id');
        Route::get('/money', [\App\Http\Controllers\Admin\MoneyController::class, 'index'])->middleware('can:money');
        Route::get('/money/download', [\App\Http\Controllers\Admin\MoneyController::class, 'download'])->middleware('can:money');
        Route::get('/reviews', [\App\Http\Controllers\Admin\ReviewsController::class, 'index']);
        Route::post('/reviews/{id}', [\App\Http\Controllers\Admin\ReviewsController::class, 'turn'])->whereNumber('id');
        Route::delete('/reviews/{id}', [\App\Http\Controllers\Admin\ReviewsController::class, 'destroy'])->whereNumber('id');
        Route::resource('discounts', DiscountsController::class)->only(['index', 'store', 'update', 'destroy'])->parameters(['discounts' => 'id']);
        Route::resource('products', ProductsController::class)->except('show')->parameters(['products' => 'id']);
        Route::get('/products/{id}/history', [HistoryController::class, 'index'])->whereNumber('id');
        Route::post('/products/{id}/history/{revision}', [HistoryController::class, 'restore'])->whereNumber(['id', 'revision']);
    });

    Route::middleware(\App\Http\Middleware\AcademyOn::class)->prefix('academy')->group(function () {
        Route::middleware('can:money')->group(function () {
            Route::get('/tuition', [\App\Http\Controllers\Admin\TuitionController::class, 'index']);
            Route::post('/tuition/charges', [\App\Http\Controllers\Admin\TuitionController::class, 'charges']);
            Route::post('/tuition/discount', [\App\Http\Controllers\Admin\TuitionController::class, 'discount']);
            Route::post('/tuition/{user}/discount', [\App\Http\Controllers\Admin\TuitionAccountController::class, 'discount'])->whereNumber('user');
            Route::delete('/tuition/{user}/discount/{discount}', [\App\Http\Controllers\Admin\TuitionAccountController::class, 'endDiscount'])->whereNumber(['user', 'discount']);
            Route::get('/tuition/{user}', [\App\Http\Controllers\Admin\TuitionAccountController::class, 'index'])->whereNumber('user');
            Route::post('/tuition/{user}', [\App\Http\Controllers\Admin\TuitionAccountController::class, 'add'])->whereNumber('user');
            Route::post('/tuition/{user}/remind', [\App\Http\Controllers\Admin\TuitionController::class, 'remind'])->whereNumber('user');
            Route::delete('/tuition/{user}/{entry}', [\App\Http\Controllers\Admin\TuitionAccountController::class, 'remove'])->whereNumber(['user', 'entry']);
        });
        Route::middleware('can:dorms')->group(function () {
            // Each screen that adds a person has its own search, open to the same people as the screen.
            Route::get('/dorms/people', [PeopleController::class, 'members'])->middleware('throttle:120,1');
            Route::resource('dorms', \App\Http\Controllers\Admin\DormsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['dorms' => 'id']);
            Route::get('/dorms/{room}', [\App\Http\Controllers\Admin\DormRoomController::class, 'index'])->whereNumber('room');
            Route::post('/dorms/{room}', [\App\Http\Controllers\Admin\DormRoomController::class, 'give'])->whereNumber('room');
            Route::delete('/dorms/{room}/{assignment}', [\App\Http\Controllers\Admin\DormRoomController::class, 'moveOut'])->whereNumber(['room', 'assignment']);
        });
        Route::middleware('can:classes')->group(function () {
            Route::get('/classes', [ClassesController::class, 'index']);
            Route::get('/classes/{id}', [ClassesController::class, 'show'])->whereNumber('id');
            Route::post('/classes/{id}/attendance', [ClassesController::class, 'attendance'])->whereNumber('id');
        });
        Route::middleware('can:mark')->group(function () {
            Route::controller(\App\Http\Controllers\Admin\GradebookController::class)->prefix('classes/{id}/grades')->whereNumber('id')->group(function () {
                Route::get('/', 'show');
                Route::post('/', 'save');
                Route::post('/items', 'add');
                Route::post('/coursework', 'coursework');
                Route::delete('/items/{item}', 'remove')->whereNumber('item');
                Route::post('/release', 'release');
                Route::post('/take-back', 'takeBack');
            });
        });
        Route::middleware('can:learning')->group(function () {
            Route::get('/transcripts/{user}', [\App\Http\Controllers\Admin\GradebookController::class, 'transcript'])->whereNumber('user');
            Route::post('/classes', [ClassesController::class, 'store']);
            Route::put('/classes/{id}', [ClassesController::class, 'update'])->whereNumber('id');
            Route::delete('/classes/{id}', [ClassesController::class, 'destroy'])->whereNumber('id');
            Route::get('/classes/people', [PeopleController::class, 'all'])->middleware('throttle:120,1');
            Route::post('/classes/{id}/students', [ClassesController::class, 'add'])->whereNumber('id');
            Route::delete('/classes/{id}/students/{place}', [ClassesController::class, 'remove'])->whereNumber(['id', 'place']);
            Route::resource('terms', TermsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['terms' => 'id']);
        });
    });
    Route::middleware('can:mark')->group(function () {
        Route::get('/questions', [QuestionsController::class, 'index']);
        Route::get('/questions/{id}', [QuestionsController::class, 'show'])->whereNumber('id');
        Route::post('/questions/{id}', [QuestionsController::class, 'answer'])->whereNumber('id');
        Route::delete('/questions/{id}', [QuestionsController::class, 'destroy'])->whereNumber('id');
        Route::get('/marking', [MarkingController::class, 'index']);
        Route::get('/marking/{id}', [MarkingController::class, 'show'])->whereNumber('id');
        Route::put('/marking/{id}', [MarkingController::class, 'update'])->whereNumber('id');
    });

    Route::middleware('can:money')->group(function () {
        Route::get('/payment-plans', [PaymentPlansController::class, 'index']);
        Route::post('/payment-plans/{id}/check', [PaymentPlansController::class, 'check'])->whereNumber('id');
        Route::delete('/payment-plans/{id}', [PaymentPlansController::class, 'destroy'])->whereNumber('id');
        Route::get('/subscriptions', [SubscriptionsController::class, 'index']);
        Route::delete('/subscriptions/{id}', [SubscriptionsController::class, 'destroy'])->whereNumber('id');
    });
    Route::middleware('can:learning')->group(function () {
        Route::get('/certificates', [CertificatesController::class, 'index']);
        Route::post('/certificates', [CertificatesController::class, 'store']);
        Route::post('/certificates/{id}/name', [CertificatesController::class, 'name'])->whereNumber('id');
        Route::post('/certificates/{id}/restore', [CertificatesController::class, 'restore'])->whereNumber('id');
        Route::delete('/certificates/{id}', [CertificatesController::class, 'destroy'])->whereNumber('id');
        Route::get('/applications', [ApplicationsController::class, 'index']);
        Route::get('/applications/{id}', [ApplicationsController::class, 'show'])->whereNumber('id');
        Route::post('/applications/approve', [ApplicationsController::class, 'approveMany']);
        Route::post('/applications/decline', [ApplicationsController::class, 'declineMany']);
        Route::post('/applications/{id}/approve', [ApplicationsController::class, 'approve'])->whereNumber('id');
        Route::post('/applications/{id}/decline', [ApplicationsController::class, 'decline'])->whereNumber('id');
        Route::get('/enrollments/people', [PeopleController::class, 'all'])->middleware('throttle:120,1');
        Route::resource('enrollments', EnrollmentsController::class)->only(['index', 'store', 'destroy'])->parameters(['enrollments' => 'id']);
    });
    Route::middleware('can:courses')->group(function () {
        Route::post('/courses/{id}/send', [CoursesController::class, 'send'])->whereNumber('id')->middleware('can:sites');
        Route::post('/programs/{id}/send', [ProgramsController::class, 'send'])->whereNumber('id')->middleware('can:sites');
        Route::get('/videos', [VideosController::class, 'index']);
        Route::get('/videos/create', [VideosController::class, 'create']);
        Route::post('/videos', [VideosController::class, 'store']);
        Route::get('/videos/{id}/edit', [VideosController::class, 'edit'])->whereNumber('id');
        Route::put('/videos/{id}', [VideosController::class, 'update'])->whereNumber('id');
        Route::delete('/videos/{id}', [VideosController::class, 'destroy'])->whereNumber('id');
        Route::get('/programs/people', [PeopleController::class, 'all'])->middleware('throttle:120,1');
        Route::resource('programs', ProgramsController::class)->except('show')->parameters(['programs' => 'id']);
        Route::post('/programs/{id}/students', [ProgramsController::class, 'addStudent'])->whereNumber('id');
        Route::put('/program-students/{id}', [ProgramsController::class, 'student'])->whereNumber('id');
        Route::delete('/program-students/{id}', [ProgramsController::class, 'removeStudent'])->whereNumber('id');
        Route::resource('courses', CoursesController::class)->except('show', 'edit')->parameters(['courses' => 'id']);
        Route::get('/courses/{id}/history', [HistoryController::class, 'index'])->whereNumber('id');
        Route::post('/courses/{id}/history/{revision}', [HistoryController::class, 'restore'])->whereNumber(['id', 'revision']);
    });
    // The course screen itself, its lessons and its assignments: also for those who teach it.
    Route::middleware(\App\Http\Middleware\TeachesCourse::class)->group(function () {
        Route::get('/courses/{id}/edit', [CoursesController::class, 'edit'])->whereNumber('id');
        Route::post('/courses/{course}/lessons/order', [LessonsController::class, 'order'])->whereNumber('course');
        Route::post('/courses/{course}/work/order', [WorksController::class, 'order'])->whereNumber('course');
        Route::get('/courses/{course}/work/create', [WorksController::class, 'create'])->whereNumber('course');
        Route::post('/courses/{course}/work', [WorksController::class, 'store'])->whereNumber('course');
        Route::get('/work/{id}/edit', [WorksController::class, 'edit'])->whereNumber('id');
        Route::put('/work/{id}', [WorksController::class, 'update'])->whereNumber('id');
        Route::post('/work/{id}/move', [WorksController::class, 'move'])->whereNumber('id');
        Route::delete('/work/{id}', [WorksController::class, 'destroy'])->whereNumber('id');
        Route::get('/courses/{course}/lessons/create', [LessonsController::class, 'create'])->whereNumber('course');
        Route::post('/courses/{course}/lessons', [LessonsController::class, 'store'])->whereNumber('course');
        Route::get('/lessons/{id}/edit', [LessonsController::class, 'edit'])->whereNumber('id');
        Route::put('/lessons/{id}', [LessonsController::class, 'update'])->whereNumber('id');
        Route::post('/lessons/{id}/move', [LessonsController::class, 'move'])->whereNumber('id');
        Route::delete('/lessons/{id}', [LessonsController::class, 'destroy'])->whereNumber('id');
        Route::get('/lessons/{id}/history', [HistoryController::class, 'index'])->whereNumber('id');
        Route::post('/lessons/{id}/history/{revision}', [HistoryController::class, 'restore'])->whereNumber(['id', 'revision']);
    });
    Route::middleware('can:forms')->group(function () {
        Route::get('/appointments', [\App\Http\Controllers\Admin\AppointmentsController::class, 'index']);
        Route::delete('/appointments/{id}', [\App\Http\Controllers\Admin\AppointmentsController::class, 'destroy'])->whereNumber('id');
        Route::resource('appointment-types', \App\Http\Controllers\Admin\AppointmentTypesController::class)->only('index', 'store', 'update', 'destroy')->parameters(['appointment-types' => 'id']);
        Route::resource('forms', FormsController::class)->except('show')->parameters(['forms' => 'id']);
        Route::get('/forms/{id}/entries', [FormsController::class, 'entries']);
        Route::get('/forms/{id}/export', [FormsController::class, 'export']);
        Route::get('/forms/{id}/entries/{entry}/files/{key}', [FormsController::class, 'file']);
        Route::post('/forms/{id}/entries/{entry}/payment', [FormsController::class, 'checkPayment']);
        Route::post('/forms/{id}/entries/{entry}/stop', [FormsController::class, 'stopPayment']);
        Route::delete('/forms/{id}/entries/{entry}', [FormsController::class, 'deleteEntry']);
        Route::post('/forms/{id}/entries/{entry}/join', [FormsController::class, 'join'])->middleware(['can:users', 'throttle:30,1']);
        Route::resource('announcements', AnnouncementsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['announcements' => 'id']);
    });
    Route::middleware('can:files')->group(function () {
        Route::get('/media/browse', [MediaController::class, 'browse']);
        Route::post('/media', [MediaController::class, 'store']);
        Route::post('/media/piece', [MediaController::class, 'piece']);
    });

    // Each of these also checks that the blog is theirs to write on.
    Route::middleware('can:write')->group(function () {
        Route::get('/blogs', [BlogsController::class, 'index']);
        Route::get('/blogs/create', [BlogsController::class, 'create']);
        Route::post('/blogs', [BlogsController::class, 'store']);
        Route::get('/blogs/{id}/edit', [BlogsController::class, 'edit'])->whereNumber('id');
        Route::put('/blogs/{id}', [BlogsController::class, 'update'])->whereNumber('id');
        Route::delete('/blogs/{id}', [BlogsController::class, 'destroy'])->whereNumber('id');
        Route::get('/blogs/{id}/followers', [BlogsController::class, 'followers'])->whereNumber('id');
        Route::delete('/blogs/{id}/followers/{follower}', [BlogsController::class, 'unfollow'])->whereNumber(['id', 'follower']);
        Route::get('/blogs/{blog}/entries', [EntriesController::class, 'index'])->whereNumber('blog');
        Route::get('/blogs/{blog}/entries/create', [EntriesController::class, 'create'])->whereNumber('blog');
        Route::post('/blogs/{blog}/entries', [EntriesController::class, 'store'])->whereNumber('blog');
        Route::get('/blogs/{blog}/entries/{entry}/edit', [EntriesController::class, 'edit'])->whereNumber(['blog', 'entry']);
        Route::put('/blogs/{blog}/entries/{entry}', [EntriesController::class, 'update'])->whereNumber(['blog', 'entry']);
        Route::delete('/blogs/{blog}/entries/{entry}', [EntriesController::class, 'destroy'])->whereNumber(['blog', 'entry']);
    });

    Route::middleware('can:content')->group(function () {
        Route::get('/trash', [\App\Http\Controllers\Admin\TrashController::class, 'index']);
        Route::post('/trash/{kind}/{id}', [\App\Http\Controllers\Admin\TrashController::class, 'restore'])->whereNumber('id');
        Route::delete('/trash/{kind}/{id}', [\App\Http\Controllers\Admin\TrashController::class, 'destroy'])->whereNumber('id');
        Route::get('/events', [EventsController::class, 'index']);
        Route::get('/events/create', [EventsController::class, 'create']);
        Route::post('/events', [EventsController::class, 'store']);
        Route::post('/events/heading', [EventsController::class, 'heading']);
        Route::get('/events/{id}/edit', [EventsController::class, 'edit'])->whereNumber('id');
        Route::put('/events/{id}', [EventsController::class, 'update'])->whereNumber('id');
        Route::delete('/events/{id}', [EventsController::class, 'destroy'])->whereNumber('id');
        Route::get('/events/{id}/history', [HistoryController::class, 'index'])->whereNumber('id');
        Route::post('/events/{id}/history/{revision}', [HistoryController::class, 'restore'])->whereNumber(['id', 'revision']);
        Route::get('/events/{id}/signups', [EventsController::class, 'signups'])->whereNumber('id');
        Route::get('/events/{id}/signups/download', [EventsController::class, 'download'])->whereNumber('id');
        Route::post('/events/{id}/copy', [EventsController::class, 'copy'])->whereNumber('id');
        Route::post('/events/{id}/signups/{signup}/check-in', [EventsController::class, 'checkIn'])->whereNumber(['id', 'signup']);
        Route::delete('/events/{id}/signups/{signup}', [EventsController::class, 'remove'])->whereNumber(['id', 'signup']);
        Route::get('/comments', [\App\Http\Controllers\Admin\CommentsController::class, 'index']);
        Route::post('/comments/{id}', [\App\Http\Controllers\Admin\CommentsController::class, 'turn'])->whereNumber('id');
        Route::delete('/comments/{id}', [\App\Http\Controllers\Admin\CommentsController::class, 'destroy'])->whereNumber('id');
        Route::get('/sermons', [SermonsController::class, 'index']);
        Route::get('/sermons/create', [SermonsController::class, 'create']);
        Route::post('/sermons', [SermonsController::class, 'store']);
        Route::get('/sermons/{id}/edit', [SermonsController::class, 'edit'])->whereNumber('id');
        Route::put('/sermons/{id}', [SermonsController::class, 'update'])->whereNumber('id');
        Route::delete('/sermons/{id}', [SermonsController::class, 'destroy'])->whereNumber('id');
        Route::resource('sections', SectionsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['sections' => 'id']);
        Route::resource('newsletters', NewslettersController::class)->only('index', 'store', 'update', 'destroy')->parameters(['newsletters' => 'id']);
        Route::get('/newsletters/{id}/preview', [NewslettersController::class, 'preview']);
        Route::post('/newsletters/{id}/send', [NewslettersController::class, 'send']);
        Route::resource('ads', AdsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['ads' => 'id']);
        Route::resource('bylines', BylinesController::class)->only('index', 'store', 'update', 'destroy')->parameters(['bylines' => 'id']);
        foreach (['pages' => PagesController::class, 'posts' => PostsController::class] as $path => $controller) {
            Route::post("/$path/translate", [$controller, 'translate'])->middleware('throttle:20,1');
            Route::get("/$path/{id}/builder", [$controller, 'builder']);
            Route::put("/$path/{id}/blocks", [$controller, 'saveBlocks']);
            Route::delete("/$path/{id}/draft", [$controller, 'discardDraft']);
            Route::get("/$path/{id}/preview", [$controller, 'preview']);
            Route::get("/$path/{id}/history", [HistoryController::class, 'index'])->whereNumber('id');
            Route::get("/$path/{id}/history/{revision}", [$controller, 'version']);
            Route::post("/$path/{id}/history/{revision}", [$controller, 'restore']);
            Route::resource($path, $controller)->except('show')->parameters([$path => 'id']);
            Route::post("/$path/{id}/copy", [$controller, 'copy'])->whereNumber('id');
            Route::post("/$path/{id}/send", [$controller, 'send'])->middleware('can:sites');
        }

        Route::post('/blocks/saved', [SavedBlocksController::class, 'store']);
        Route::delete('/blocks/saved/{saved}', [SavedBlocksController::class, 'destroy']);

        // The builder asks for each block as the public page would draw it.
        Route::post('/blocks/draw', [PagesController::class, 'draw'])->middleware('throttle:600,1');



        Route::get('/menus', [MenusController::class, 'index']);
        Route::put('/menus/{location}', [MenusController::class, 'update']);

        Route::get('/broken-links', [\App\Http\Controllers\Admin\BrokenLinksController::class, 'index']);
        Route::post('/broken-links/find', [\App\Http\Controllers\Admin\BrokenLinksController::class, 'find'])->middleware('throttle:10,1');
        Route::post('/broken-links/ask', [\App\Http\Controllers\Admin\BrokenLinksController::class, 'ask'])->middleware('throttle:300,1');
        Route::get('/media', [MediaController::class, 'index']);
        Route::put('/media/{media}', [MediaController::class, 'update']);
        Route::post('/media/{media}/adjust', [MediaController::class, 'adjust'])->middleware('throttle:30,1');
        Route::post('/media/{media}/original', [MediaController::class, 'original'])->middleware('throttle:30,1');
        Route::get('/media/{media}/used', [MediaController::class, 'used']);
        Route::delete('/media/{media}', [MediaController::class, 'destroy']);
    });

    Route::middleware('can:users')->group(function () {
        Route::get('/users/download', [UsersController::class, 'download']);
        Route::get('/users/{user}', [UsersController::class, 'show'])->whereNumber('user');
        Route::get('/users/{user}/donations', [\App\Http\Controllers\DonationsController::class, 'theirs'])->whereNumber('user')->middleware('can:money');
        Route::resource('users', UsersController::class)->only('index', 'store', 'update', 'destroy');
        Route::resource('groups', GroupsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['groups' => 'id']);
        Route::resource('member-levels', MemberLevelsController::class)->only('index', 'store', 'update', 'destroy')->parameters(['member-levels' => 'id']);
        Route::post('/users/{user}/add-to-sites', [UsersController::class, 'addToSites'])->middleware('can:sites');
        Route::post('/users/{user}/number', [UsersController::class, 'number']);
        Route::post('/users/{user}/password-link', [UsersController::class, 'passwordLink']);
        Route::post('/users/{user}/password-email', [UsersController::class, 'passwordEmail']);
        Route::get('/users/{user}/files/{key}', [UsersController::class, 'file']);
        Route::post('/users/{user}/two-step-off', [UsersController::class, 'twoStepOff'])->middleware('can:owner');
        Route::post('/users/{user}/approve', [UsersController::class, 'approve']);
        Route::post('/users/{user}/decline', [UsersController::class, 'decline']);
        Route::post('/users/{user}/site-access', [UsersController::class, 'siteAccess'])->middleware('can:owner-sites');

        Route::get('/translations', [TranslationsController::class, 'index']);
        Route::post('/translations', [TranslationsController::class, 'store']);
        Route::post('/translations/missing', [TranslationsController::class, 'missing']);
        Route::post('/translations/preview', [TranslationsController::class, 'preview']);
        Route::get('/translations/fixes', [TranslationsController::class, 'fixes'])->middleware('can:owner');
        Route::post('/translations/fixes', [TranslationsController::class, 'sendFixes'])->middleware(['can:owner', 'throttle:5,1']);
        Route::put('/translations/{id}', [TranslationsController::class, 'update']);
    });

    Route::middleware('can:sites')->group(function () {
        Route::get('/connected-sites', [ConnectedSitesController::class, 'index']);
        Route::get('/connected-sites/{id}/users', [ConnectedSitesController::class, 'users'])->middleware('can:users');
        Route::get('/connected-sites/{id}/open', [ConnectedSitesController::class, 'open']);
        Route::post('/connected-sites/{id}/check', [ConnectedSitesController::class, 'check']);
        Route::middleware('can:owner')->group(function () {
            Route::post('/connected-sites', [ConnectedSitesController::class, 'store']);
            Route::post('/connected-sites/code', [ConnectedSitesController::class, 'code']);
            Route::put('/connected-sites/{site}', [ConnectedSitesController::class, 'update']);
            Route::delete('/connected-sites/{site}', [ConnectedSitesController::class, 'destroy']);
        });
    });

    Route::middleware('can:owner-sites')->group(function () {
        Route::resource('circles', CirclesController::class)->only('index', 'store', 'update', 'destroy')->parameters(['circles' => 'id']);
        Route::get('/activity', [ActivityController::class, 'index']);
    });
});
