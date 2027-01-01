<?php

namespace App\Http\Controllers\Admin;

use App\Support\Told;
use App\Services\WordingContribution;
use App\Services\Installer;
use App\Http\Controllers\Controller;
use App\Mail\SiteNotice;
use App\Models\Ad;
use App\Models\Media;
use App\Models\PushSubscription;
use App\Services\AppIcon;
use App\Services\CopyMode;
use App\Models\Setting;
use App\Models\ShopKey;
use App\Models\User;
use App\Models\Template;
use App\Blocks\Templates;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\MailConfig;
use App\Services\Notifier;
use App\Services\PayPal;
use App\Services\SelfUpdate;
use App\Services\StarterSite;
use App\Services\Theme;
use App\Services\Usps;
use App\Services\TaxFiles;
use App\Models\Product;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use App\Support\Shipping;
use App\Support\Tax;
use App\Support\Woo;
use App\Support\Countries;
use App\Services\Design;
use App\Support\Addresses;
use App\Support\Duplicates;
use App\Support\MemberNumber;
use App\Support\Questions;
use App\Support\Notice;
use App\Support\Registration;
use App\Support\SermonSection;
use App\Models\Page;
use Closure;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use App\Support\SignupMessages;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use RuntimeException;
use Throwable;

/**
 * Every setting on one screen. A new setting goes in a tab here. Each tab is sent only to those
 * who may use it, and each route checks that again.
 */
class SettingsController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        return Inertia::render('settings', [
            'tab' => (string) $request->query('tab', ''),
            'devices' => PushSubscription::where('user_id', $user->id)->count(),
            // Looked at once a day: a site moved or set up by hand may be showing its own folder.
            'exposed' => $user->can('owner') && ! app()->environment('local', 'testing')
                && Cache::remember('folder-on-show', 86400, fn () => Installer::folderIsOnShow((string) config('app.url'))),
            'backup' => $user->can('owner'),
            'statistics' => $user->can('owner') ? ['number' => (string) \App\Support\Statistics::number(),
                'cookies' => ['on' => ! empty(Setting::group('cookies')['on']), 'text' => (string) (Setting::group('cookies')['text'] ?? ''), 'link' => (string) (Setting::group('cookies')['link'] ?? '')]] : null,
            'icon' => $user->can('owner') ? [
                'name' => config('app.name'),
                'timezone' => \App\Support\Today::zone(),
                'preview' => AppIcon::url('icon-192.png'), 'chosen' => filled(AppIcon::saved()['folder'] ?? null),
                'color' => AppIcon::saved()['color'] ?? '#ffffff', 'smallest' => AppIcon::SMALLEST,
                // Kept so the colour can be changed alone, while that picture is still in the library.
                'media' => Media::whereKey(AppIcon::saved()['media'] ?? 0)->value('id'),
            ] : null,
            'appearance' => $user->can('owner') ? $this->look() : null,
            'newsletter' => $user->can('owner') ? NewsletterSetupController::values() : null,
            // Code that runs on every visitor's page, so the owner's alone.
            'ads' => $user->can('owner') ? [
                'spots' => collect(Ad::spots())->map(fn (string $name, string $key) => ['key' => $key, 'name' => $name])->values(),
                'head' => Setting::group('ads')['head'] ?? '',
                'codes' => (object) collect(Ad::spots())->map(fn (string $name, string $key) => Setting::group('ads')['code_'.$key] ?? '')->all(),
            ] : null,
            'store' => $user->can('users') ? $this->store() : null,
            'migration' => $user->can('owner') ? MigrationController::values() : null,
            'redirects' => $user->can('users') ? ['list' => collect(Setting::group('redirects')['list'] ?? [])->map(fn (string $to, string $from) => "/$from $to")->implode("\n")] : null,
            'told' => $user->can('users') ? [
                'people' => User::whereIn('role', Registration::STAFF)->orderBy('name')->get(['id', 'name']),
                'kinds' => collect(Told::KINDS)->mapWithKeys(fn (string $kind) => [$kind => [
                    'notify' => Setting::group('told')[$kind]['notify'] ?? [], 'emails' => implode("\n", Setting::group('told')[$kind]['emails'] ?? []),
                ]])->all(),
            ] : null,
            'certificate' => $user->can('users') ? $this->certificate() : null,
            'library' => $user->can('users') ? $this->library() : null,
            'sermons' => $user->can('users') ? $this->sermons() : null,
            'community' => $user->can('owner') ? ['comments' => \App\Support\Community::comments(), 'guests' => \App\Support\Community::guests(), 'directory' => \App\Support\Community::directory()] : null,
            'academy' => $user->can('users') ? ['on' => \App\Services\Academy::on(), 'scale' => \App\Services\Gradebook::scaleText(), 'pass' => \App\Services\Gradebook::pass(),
                'by' => Setting::group('academy')['by'] ?? '', 'rate' => (string) (Setting::group('academy')['rate'] ?? ''), 'fee' => (string) (Setting::group('academy')['fee'] ?? ''),
                'parts' => (string) (Setting::group('academy')['parts'] ?? ''), 'remind' => (string) (Setting::group('academy')['remind'] ?? 14), 'hold' => (bool) (Setting::group('academy')['hold'] ?? false),
                'programs' => \App\Models\Program::orderBy('title')->get(['id', 'title'])->map(fn ($one) => [
                    'id' => $one->id, 'title' => $one->title,
                    'by' => Setting::group('academy')['programs'][$one->id]['by'] ?? '', 'rate' => (string) (Setting::group('academy')['programs'][$one->id]['rate'] ?? ''),
                ])->all()] : null,
            'mail' => $user->can('owner') ? $this->mailValues() : null,
            'copy' => $user->can('owner') && CopyMode::on(),
            'templates' => $user->can('users') ? $this->templates() : null,
            'stickyHeader' => (bool) (Design::draft('template:header')['sticky'] ?? Setting::group('header')['sticky'] ?? false),
            'languageChoices' => $user->can('users') ? [
                'added' => (object) Languages::others(),
                'site' => Languages::site(),
                'available' => (object) array_diff_key(Languages::AVAILABLE, Languages::all()),
            ] : null,
            'translator' => $user->can('owner') ? ['model' => Setting::group('translator')['model'] ?? MachineTranslator::DEFAULT_MODEL] : null,
            'github' => $user->can('owner') ? ['saved' => filled(Setting::group('github')['token'] ?? null), 'repository' => config('cms.repository')] : null,
            'accounts' => $user->can('users') ? $this->accountValues() : null,
            'paypal' => $user->can('owner') ? [
                'client_id' => Setting::group('paypal')['client_id'] ?? '',
                'mode' => Setting::group('paypal')['mode'] ?? 'sandbox',
                'saved' => filled(Setting::group('paypal')['secret'] ?? null),
            ] : null,
            'updates' => $user->can('owner') ? $this->release() : null,
        ]);
    }

    /** The style and own changes being worked on: the draft where there is one. */
    private function look(): array
    {
        $draft = Design::draft('look');
        $look = $draft ?? Design::live('look');

        return [
            'theme' => $theme = isset(Theme::themes()[$look['theme'] ?? '']) ? $look['theme'] : Theme::BASE,
            'style' => isset(Theme::styles($theme)[$look['style']]) ? $look['style'] : Theme::BASE,
            'design' => (object) Theme::clean($look['design']),
            'drafted' => $draft !== null,
            'history' => Design::history('look'),
            'fields' => Theme::fields(),
            // Each style's own values: what shows while the site has not changed them.
            'starters' => collect(StarterSite::all())->map(fn (array $one, string $key) => ['key' => $key] + $one)->values(),
            'fresh' => StarterSite::fresh(),
            'waiting' => count(Design::drafts()),
            'sites' => auth()->user()->reachableSites()->orderBy('name')->get(['connected_sites.id', 'name']),
            'circles' => \App\Models\Circle::has('sites')->orderBy('name')->get(['id', 'name']),
            'themes' => collect(Theme::themes())->map(fn (array $one, string $key) => ['key' => $key] + $one + [
                'styles' => collect(Theme::styles($key))->map(fn (string $name, string $style) => ['key' => $style, 'name' => $name, 'tokens' => Theme::style($style, $key)])->values(),
            ])->values(),
        ];
    }

    private function templates(): array
    {
        $changed = Template::pluck('type')->all();

        $drafts = Design::drafts();

        return collect(Templates::labels())->map(fn (string $label, string $key) => [
            'key' => $key, 'label' => $label, 'changed' => in_array($key, $changed, true),
            'drafted' => isset($drafts["template:$key"]), 'history' => Design::history("template:$key"),
            // Where an earlier layout of this kind can be looked at, if such a page exists.
            'at' => TemplatesController::example($key),
        ])->values()->all();
    }

    private function store(): array
    {
        $saved = Setting::group('store');

        return [
            'reminders' => Gate::allows('owner') ? ['cart' => \App\Services\CartReminders::on(), 'low_stock' => (int) (Setting::group('reminders')['low_stock'] ?? 0)] : null,
            'pirate' => Gate::allows('owner') ? [
                'url' => url('/'), 'made' => session('new_key'), 'calls' => Woo::calls(),
                'keys' => ShopKey::latest('id')->get()->map(fn (ShopKey $key) => ['id' => $key->id, 'name' => $key->name, 'used' => $key->last_used_at?->diffForHumans()])->all(),
            ] : null,
            'currency' => Money::currency(), 'currencies' => PayPal::CURRENCIES, 'priced' => Product::exists(),
            'people' => User::all()->filter(fn (User $user) => Gate::forUser($user)->allows('orders'))->map->only(['id', 'name'])->values(),
            'notify' => $saved['notify'] ?? [], 'emails' => implode("\n", $saved['emails'] ?? []),
            'shipping' => array_map(fn (array $one) => [
                'name' => $one['name'], 'price' => Money::typed($one['price']), 'extra' => $one['extra'] ? Money::typed($one['extra']) : '',
                'free_over' => Money::typed($one['free_over']), 'countries' => implode(', ', $one['countries']), 'only' => $one['only'] ?? '',
            ], Shipping::methods()),
            'tax_rates' => Tax::written(), 'tax_name' => $saved['tax_name'] ?? '', 'tax_shipping' => Tax::onShipping(),
            'usps' => Usps::options(), 'services' => Usps::SERVICES, 'abroad' => Usps::ABROAD,
            'taxFiles' => collect(TaxFiles::states())->map(fn (array $held, string $state) => ['state' => $state, 'fetched' => $held['fetched'], 'areas' => $held['areas']])->values(),
            'taxStates' => TaxFiles::STATES,
            'keys' => Gate::allows('owner') ? ['client_id' => Setting::group('usps')['client_id'] ?? '', 'saved' => filled(Setting::group('usps')['secret'] ?? null)] : null,
        ];
    }

    public function saveStore(Request $request)
    {
        $currency = (string) $request->input('currency');
        $amount = ['numeric', 'min:0', 'max:1000000', 'decimal:0,'.PayPal::decimals($currency)];
        $data = $request->validate([
            'currency' => ['required', Rule::in(PayPal::CURRENCIES)],
            'notify' => ['array'], 'notify.*' => ['integer'],
            'emails' => ['nullable', 'string', 'max:2000'],
            'shipping' => ['array', 'max:30'],
            'usps' => ['array'], 'usps.origin' => ['nullable', 'regex:/^\d{5}$/', 'required_with:usps.services,usps.abroad'],
            'usps.services' => ['array'], 'usps.services.*' => [Rule::in(array_keys(Usps::SERVICES))],
            'usps.abroad' => ['array'], 'usps.abroad.*' => [Rule::in(array_keys(Usps::ABROAD))],
            'usps.length' => ['nullable', 'numeric', 'min:1', 'max:100'], 'usps.width' => ['nullable', 'numeric', 'min:0.25', 'max:100'],
            'usps.height' => ['nullable', 'numeric', 'min:0.25', 'max:100'], 'usps.packing' => ['nullable', 'numeric', 'min:0', 'max:160'],
            'tax_rates' => ['nullable', 'string', 'max:200000'], 'tax_name' => ['nullable', 'string', 'max:60'], 'tax_shipping' => ['boolean'],
            'shipping.*.name' => ['required', 'string', 'max:100'],
            'shipping.*.price' => ['required', ...$amount],
            'shipping.*.extra' => ['nullable', ...$amount],
            'shipping.*.free_over' => ['nullable', ...$amount],
            'shipping.*.countries' => ['nullable', 'string', 'max:1000'],
            'shipping.*.only' => ['nullable', 'string', 'max:60'],
        ]);

        $shipping = [];

        foreach (array_values($data['shipping'] ?? []) as $i => $one) {
            $countries = array_values(array_unique(array_filter(preg_split('/[\s,]+/', strtoupper($one['countries'] ?? '')))));

            if ($wrong = array_filter($countries, fn (string $code) => ! Countries::has($code))) {
                throw ValidationException::withMessages(["shipping.$i.countries" => __('Not a country code: :codes', ['codes' => implode(', ', $wrong)])]);
            }

            $shipping[] = [
                'name' => $one['name'], 'price' => Money::keep($one['price'], $currency), 'extra' => Money::keep($one['extra'] ?? 0, $currency),
                'free_over' => filled($one['free_over'] ?? null) ? Money::keep($one['free_over'], $currency) : null, 'countries' => $countries,
                'only' => trim((string) ($one['only'] ?? '')),
            ];
        }

        [$rates, $unread] = Tax::parse($data['tax_rates'] ?? null);

        if ($unread) {
            throw ValidationException::withMessages(['tax_rates' => __('These lines could not be read: :lines', ['lines' => implode(', ', array_slice($unread, 0, 10))])]);
        }

        // Settings that would leave a buyer with no way to send, and so no way to pay, are refused.
        if ($services = array_values($data['usps']['services'] ?? [])) {
            if ($currency !== 'USD') {
                throw ValidationException::withMessages(['usps.services' => __('USPS prices are in US dollars, so the shop has to sell in US dollars to use them.')]);
            }

            if ($shipping === []) {
                if (array_diff($services, ['MEDIA_MAIL']) === []) {
                    throw ValidationException::withMessages(['usps.services' => __('Media Mail carries only books and the like. Choose another USPS service too, or add a way of sending of your own.')]);
                }

                $without = Product::with('variants')->where('published', true)->where('kind', 'physical')->get()->filter(Usps::weightless(...));

                if ($without->isNotEmpty()) {
                    throw ValidationException::withMessages(['usps.services' => __('These products need a weight first, or add a way of sending of your own: :products', ['products' => $without->take(5)->pluck('title')->implode(', ')])]);
                }
            }
        }

        if (($data['usps']['abroad'] ?? []) && $currency !== 'USD') {
            throw ValidationException::withMessages(['usps.services' => __('USPS prices are in US dollars, so the shop has to sell in US dollars to use them.')]);
        }

        Setting::saveGroup('store', [
            'usps' => ['origin' => (string) ($data['usps']['origin'] ?? ''), 'services' => array_values($data['usps']['services'] ?? []), 'abroad' => array_values($data['usps']['abroad'] ?? [])]
                + array_map(floatval(...), array_filter(array_intersect_key($data['usps'] ?? [], Usps::BOX), filled(...))) + Usps::BOX,
            'tax_rates' => $rates, 'tax_name' => $data['tax_name'] ?? '', 'tax_shipping' => (bool) ($data['tax_shipping'] ?? false),
            'currency' => $currency, 'notify' => array_map(intval(...), $data['notify'] ?? []),
            'emails' => Addresses::parse($data['emails'] ?? null, 'emails'), 'shipping' => $shipping,
        ]);
        Notice::success(__('Saved'));

        return back();
    }

    /** For a service that asks for keys to be typed in. */
    public function makeShopKey()
    {
        [, $key, $secret] = ShopKey::make('Pirate Ship');

        return back()->with('new_key', ['key' => $key, 'secret' => $secret]);
    }

    public function removeShopKey(int $id)
    {
        ShopKey::findOrFail($id)->delete();
        Notice::success(__('Disconnected'));

        return back();
    }

    public function saveUsps(Request $request)
    {
        $data = $request->validate(['client_id' => ['required', 'string', 'max:255'], 'secret' => ['nullable', 'string', 'max:255']]);

        if (blank($data['secret'] ?? null)) {
            $data['secret'] = Setting::group('usps')['secret'] ?? null;
        }

        Setting::saveGroup('usps', $data);
        Notice::success(__('Saved'));

        return back();
    }

    /** Gets a state's sales tax files, so that any address in it can be taxed. */
    public function fetchTax(Request $request, TaxFiles $files)
    {
        $state = strtoupper((string) $request->validate(['state' => ['required', Rule::in(TaxFiles::STATES)]])['state']);
        ini_set('memory_limit', '512M');

        try {
            $files->fetch($state);
            Notice::success(__('Tax is now looked up for any address in :state.', compact('state')));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('The tax files were not fetched'), mb_substr($e->getMessage(), 0, 300));
        }

        return back();
    }

    public function forgetTax(string $state)
    {
        TaxFiles::forget($state);
        Notice::success(__('Saved'));

        return back();
    }

    /** Asks for a real price, so keys and permissions are both proven. */
    public function checkUsps(Usps $usps)
    {
        $zip = Usps::options()['origin'];

        try {
            $zip !== '' ? $usps->price('USPS_GROUND_ADVANTAGE', $zip, $zip, 16) : $usps->token();
            Notice::success(__('USPS answered with a price.'));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('USPS did not give a price'), mb_substr($e->getMessage(), 0, 300));
        }

        return back();
    }

    public function saveStatistics(Request $request)
    {
        $request->merge(['number' => mb_strtoupper(trim((string) $request->input('number'))) ?: null]);
        $data = $request->validate(['number' => ['nullable', 'regex:/^G-[A-Z0-9]{4,20}$/']], ['number.regex' => __('The number starts with G- and has only letters and digits after it.')]);
        Setting::saveGroup('statistics', ['number' => $data['number'] ?? null]);
        Notice::success(__('Saved'));

        return back();
    }

    public function saveReminders(Request $request)
    {
        Setting::saveGroup('reminders', $request->validate(['cart' => ['required', 'boolean'], 'low_stock' => ['required', 'integer', 'min:0', 'max:10000']]));
        Notice::success(__('Saved'));

        return back();
    }

    public function saveCommunity(Request $request)
    {
        Setting::saveGroup('community', $request->validate(['comments' => ['required', 'boolean'], 'guests' => ['required', 'boolean'], 'directory' => ['required', 'boolean']]));
        Notice::success(__('Saved'));

        return back();
    }

    public function saveCookies(Request $request)
    {
        $data = $request->validate([
            'on' => ['required', 'boolean'], 'text' => ['nullable', 'string', 'max:300'],
            'link' => ['nullable', 'string', 'max:500', 'regex:~^(/|https?://)~'],
        ], ['link.regex' => __('The address starts with / or https://')]);
        Setting::saveGroup('cookies', $data);
        Notice::success(__('Saved'));

        return back();
    }

    public function saveName(Request $request)
    {
        Setting::saveGroup('site', array_merge(Setting::group('site'), array_filter($request->validate(['name' => ['required', 'string', 'max:100'], 'timezone' => ['nullable', 'timezone:all']]))));
        Notice::success(__('Saved'));

        return back();
    }

    public function saveIcon(Request $request, AppIcon $icon)
    {
        $data = $request->validate([
            'media' => ['required', 'integer'],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
        ]);
        $media = Media::find($data['media']);
        $sides = [$media?->width, $media?->height];

        if (! $media || ! str_starts_with($media->type, 'image/') || min($sides) < AppIcon::SMALLEST || max($sides) > AppIcon::LARGEST) {
            throw ValidationException::withMessages(['media' => __('Choose a picture between :small and :large pixels on each side.',
                ['small' => AppIcon::SMALLEST, 'large' => AppIcon::LARGEST])]);
        }

        // The icon is public, so a picture kept for members cannot become it.
        if ($media->disk === 'local') {
            throw ValidationException::withMessages(['media' => __('That picture is kept for members, and the icon is seen by everyone.')]);
        }

        try {
            $icon->use($media, $data['color']);
        } catch (Throwable $e) {
            report($e);

            throw ValidationException::withMessages(['media' => $e instanceof RuntimeException && str_contains($e->getFile(), 'AppIcon')
                ? $e->getMessage() : __('That picture could not be read. Try a PNG or JPEG.')]);
        }

        Notice::success(__('Saved'));

        return back();
    }

    public function removeIcon(AppIcon $icon)
    {
        $icon->reset();
        Notice::success(__('The built-in icon is back.'));

        return back();
    }

    public function testNotification(Request $request, Notifier $notifier)
    {
        $failed = $notifier->send(
            [$request->user()],
            fn () => __('Notifications are working'),
            fn () => __('You will be told here when something at :site needs you.', ['site' => config('app.name')]),
            url('/admin/settings?tab=notifications'),
        );

        if ($failed !== []) {
            Notice::error(__('Not sent'), implode(', ', $failed));
        } elseif (! PushSubscription::where('user_id', $request->user()->id)->exists()) {
            Notice::success(__('Sent by email. No device has notifications turned on.'));
        } else {
            Notice::success(__('Sent'));
        }

        return back();
    }

    public function saveMail(Request $request)
    {
        $values = $request->validate([
            'host' => ['required', 'string', 'max:255'],
            'port' => ['required', 'integer', 'between:1,65535'],
            'username' => ['nullable', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
            'from_address' => ['required', 'email'],
            'from_name' => ['required', 'string', 'max:120'],
        ]);

        if (blank($values['password'] ?? null)) {
            $values['password'] = Setting::group('mail')['password'] ?? null;
        }

        Setting::saveGroup('mail', $values);
        MailConfig::apply();
        Notice::success(__('Mail settings saved'));

        return back();
    }

    public function copy(Request $request)
    {
        Setting::saveGroup('copy', ['on' => (bool) $request->validate(['on' => ['required', 'boolean']])['on']]);
        Notice::success(__('Saved'));

        return back();
    }

    /** Saves first, so the test uses what is on the screen. */
    public function testMail(Request $request)
    {
        $this->saveMail($request);

        try {
            $to = $request->user()->email;
            Mail::to($to)->send(new SiteNotice(__('Test email'), __('Mail from :site is working.', ['site' => config('app.name')])));
            Notice::success(__('Test email sent to :email', ['email' => $to]));
        } catch (Throwable $e) {
            Notice::error(__('The test email was not sent'), $e->getMessage());
        }

        return back();
    }

    /** @return array<string, mixed> */
    private function library(): array
    {
        $saved = Setting::group('library');

        return [
            'monthly' => Money::typed(($saved['monthly'] ?? 0) ?: null), 'yearly' => Money::typed(($saved['yearly'] ?? 0) ?: null), 'first_yearly' => Money::typed(($saved['first_yearly'] ?? 0) ?: null),
            'intro' => $saved['intro'] ?? '', 'currency' => Money::currency(), 'paypal' => app(PayPal::class)->configured(),
        ];
    }

    public function saveLibrary(Request $request)
    {
        $price = ['nullable', 'numeric', 'min:0', 'max:1000000', 'decimal:0,'.PayPal::decimals(Money::currency())];
        $data = $request->validate(['monthly' => $price, 'yearly' => $price, 'first_yearly' => $price, 'intro' => ['nullable', 'string', 'max:1000']]);
        Setting::saveGroup('library', [
            'monthly' => filled($data['monthly'] ?? null) ? Money::keep($data['monthly']) : null,
            'yearly' => filled($data['yearly'] ?? null) ? Money::keep($data['yearly']) : null,
            'first_yearly' => filled($data['first_yearly'] ?? null) ? Money::keep($data['first_yearly']) : null,
            'intro' => $data['intro'] ?? null,
        ]);
        Notice::success(__('Saved'));

        return back();
    }

    /** @return array<string, mixed> */
    private function sermons(): array
    {
        $saved = Setting::group('sermons');

        return [
            ...collect(SermonSection::LABELS)->mapWithKeys(fn (string $key) => [$key => $saved[$key] ?? ''])->all(),
            'podcast_about' => $saved['podcast_about'] ?? '', 'podcast_image' => $saved['podcast_image'] ?? '',
            'path' => SermonSection::path(), 'passage_on' => SermonSection::shows('passage'), 'service_on' => SermonSection::shows('service'),
            'defaults' => SermonSection::defaults(), 'address' => url('/'),
        ];
    }

    public function saveAds(Request $request)
    {
        $data = $request->validate(['head' => ['nullable', 'string', 'max:5000'], 'codes' => ['array'], 'codes.*' => ['nullable', 'string', 'max:5000']]);
        $saved = ['head' => trim((string) ($data['head'] ?? ''))];

        foreach (array_keys(Ad::spots()) as $spot) {
            $saved['code_'.$spot] = trim((string) ($data['codes'][$spot] ?? ''));
        }

        Setting::saveGroup('ads', $saved);
        Notice::success(__('Saved'));

        return back();
    }

    public function saveAcademy(Request $request)
    {
        $data = $request->validate([
            'on' => ['required', 'boolean'],
            'scale' => ['nullable', 'string', 'max:2000', function (string $field, mixed $value, \Closure $fail) {
                if (\App\Services\Gradebook::parse((string) $value) === null) {
                    $fail(__('Write each line as letter, lowest percent, points, such as “A 90 4”, ending with a line that starts at 0. I, W and P are taken.'));
                }
            }],
            'pass' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'by' => ['nullable', 'in:credit,term'],
            'rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'parts' => ['nullable', 'integer', 'min:0', 'max:36'],
            'remind' => ['nullable', 'integer', 'min:0', 'max:365'],
            'hold' => ['boolean'],
            'programs' => ['array'],
            'programs.*.id' => ['required', 'integer'],
            'programs.*.by' => ['nullable', 'in:credit,term'],
            'programs.*.rate' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
        ]);
        // Only the programs charged differently from the rest are kept.
        $data['programs'] = collect($data['programs'] ?? [])->filter(fn (array $one) => ! empty($one['by']))
            ->mapWithKeys(fn (array $one) => [$one['id'] => ['by' => $one['by'], 'rate' => $one['rate'] ?? 0]])->all();
        // What is left empty goes back to the usual.
        Setting::saveGroup('academy', array_filter($data, fn ($value) => $value !== null && $value !== ''));
        Notice::success(__('Saved'));

        return back();
    }

    public function saveSermons(Request $request)
    {
        $label = ['nullable', 'string', 'max:60'];
        $request->merge(['path' => Str::lower(trim((string) $request->input('path'), " /")) ?: 'sermons']);
        $data = $request->validate([
            ...array_fill_keys(SermonSection::LABELS, $label),
            'passage_on' => ['boolean'],
            'service_on' => ['boolean'],
            'podcast_about' => ['nullable', 'string', 'max:1000'],
            'podcast_image' => ['nullable', 'string', 'max:500', 'regex:~^(/|https://)~'],
            'path' => ['required', 'string', 'max:60', 'regex:/^[a-z0-9]+(-[a-z0-9]+)*$/', function (string $name, mixed $value, Closure $fail) {
                // Whatever the site already answers at, and any page's own address, is taken.
                $taken = collect(Route::getRoutes()->getRoutes())->map(fn ($route) => explode('/', $route->uri())[0])->contains($value)
                    || in_array($value, Page::RESERVED, true) || Page::where('slug', $value)->exists();

                if ($value !== 'sermons' && $taken) {
                    $fail(__('That address is already used by something else on this site.'));
                }
            }],
        ]);
        Setting::saveGroup('sermons', $data);
        Notice::success(__('Saved'));

        return back();
    }

    /** @return array<string, mixed> */
    private function certificate(): array
    {
        $saved = Setting::group('certificate');
        $picture = fn (string $key) => Media::find($saved[$key] ?? 0)?->only(['id', 'thumb_url']);

        return [
            'organization' => $saved['organization'] ?? '', 'heading' => $saved['heading'] ?? '', 'statement' => $saved['statement'] ?? '',
            'signer' => $saved['signer'] ?? '', 'signer_title' => $saved['signer_title'] ?? '', 'logo' => $picture('logo'), 'signature' => $picture('signature'),
            'defaults' => ['organization' => config('app.name'), 'heading' => __('Certificate of completion'), 'statement' => __('has successfully completed')],
        ];
    }

    public function saveCertificate(Request $request)
    {
        // Anyone holding the address sees the certificate, so its pictures must be ones all may see.
        $picture = ['nullable', 'integer', Rule::exists('media', 'id')->where(fn ($query) => $query->where('type', 'like', 'image/%')->where('disk', '!=', 'local'))];
        $data = $request->validate([
            'organization' => ['nullable', 'string', 'max:150'], 'heading' => ['nullable', 'string', 'max:150'], 'statement' => ['nullable', 'string', 'max:300'],
            'signer' => ['nullable', 'string', 'max:150'], 'signer_title' => ['nullable', 'string', 'max:150'], 'logo' => $picture, 'signature' => $picture,
        ]);
        Setting::saveGroup('certificate', $data);
        Notice::success(__('Saved'));

        return back();
    }

    /** One on each line: the address on the old site, then where it leads here. */
    public function saveRedirects(Request $request)
    {
        $data = $request->validate(['list' => ['nullable', 'string', 'max:100000']]);
        $list = [];

        foreach (preg_split('/\R/', (string) ($data['list'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $at => $line) {
            $parts = preg_split('/\s+/', trim($line), -1, PREG_SPLIT_NO_EMPTY);

            if ($parts === []) {
                continue;
            }

            // A whole old address is taken too; only what follows the site's name counts.
            $from = mb_strtolower(trim(rawurldecode((string) parse_url($parts[0], PHP_URL_PATH)), '/'));

            if (count($parts) !== 2 || $from === '' || ! preg_match('~^(https://|/(?!/))~', $parts[1])) {
                throw ValidationException::withMessages(['list' => __('Line :line needs the old address, a space, then the new one starting with / or https://.', ['line' => $at + 1])]);
            }

            $list[$from] = $parts[1];
        }

        Setting::saveGroup('redirects', ['list' => $list]);
        Notice::success(__('Saved'));

        return back();
    }

    public function saveTold(Request $request)
    {
        $data = $request->validate([
            'kinds' => ['required', 'array:'.implode(',', Told::KINDS)],
            'kinds.*.notify' => ['array'],
            'kinds.*.notify.*' => ['integer', Rule::in(User::whereIn('role', Registration::STAFF)->pluck('id'))],
            'kinds.*.emails' => ['nullable', 'string', 'max:2000'],
        ]);

        Setting::saveGroup('told', collect(Told::KINDS)->mapWithKeys(fn (string $kind) => [$kind => [
            'notify' => array_map(intval(...), $data['kinds'][$kind]['notify'] ?? []),
            'emails' => Addresses::parse($data['kinds'][$kind]['emails'] ?? null, "kinds.$kind.emails"),
        ]])->all());
        Notice::success(__('Saved'));

        return back();
    }

    private function accountValues(): array
    {
        $settings = Setting::group('accounts');

        return [
            'registration' => Registration::mode(),
            'notify' => User::whereIn('role', Registration::STAFF)->whereIn('id', $settings['notify'] ?? [])->pluck('id')->all(),
            'emails' => implode("\n", $settings['emails'] ?? []),
            'copies' => implode("\n", $settings['copies'] ?? []),
            'questions' => Registration::questions(),
            'messages' => collect(SignupMessages::KEYS)->mapWithKeys(fn (string $key) => [$key => Registration::settings()['messages'][$key] ?? ''])->all(),
            'defaults' => collect(SignupMessages::KEYS)->mapWithKeys(fn (string $key) => [$key => SignupMessages::default($key)])->all(),
            'numbers' => MemberNumber::settings(),
            'duplicates' => Duplicates::settings(),
            'people' => User::whereIn('role', Registration::STAFF)->orderBy('name')->get(['id', 'name']),
        ];
    }

    public function saveAccounts(Request $request)
    {
        $data = $request->validate([
            'registration' => ['required', Rule::in(Registration::MODES)],
            'notify' => ['array'],
            'notify.*' => ['integer', Rule::in(User::whereIn('role', Registration::STAFF)->pluck('id'))],
            'emails' => ['nullable', 'string', 'max:2000'],
            // Room for an application asked at sign-up.
            'questions' => ['array', 'max:80'],
            ...Questions::editing('questions'),
            'messages' => ['array'],
            'messages.*' => ['nullable', 'string', 'max:2000'],
            'copies' => ['nullable', 'string', 'max:2000'],
            'numbers.on' => ['boolean'],
            'numbers.pattern' => ['required_if_accepted:numbers.on', 'nullable', 'string', 'max:100'],
            'numbers.start' => ['nullable', 'integer', 'min:1', 'max:100000000'],
            'numbers.when' => ['nullable', 'in:signup,approval'],
            'duplicates.compare' => ['array', 'max:40'],
            'duplicates.compare.*' => ['string', 'max:100'],
            'duplicates.ignore' => ['nullable', 'string', 'max:500'],
        ]);

        $questions = Questions::clean($data['questions'] ?? [], 'questions');
        $numbers = ($data['numbers'] ?? []) + MemberNumber::settings();

        if (! empty($numbers['on']) && $problem = MemberNumber::problem((string) $numbers['pattern'], $questions)) {
            throw ValidationException::withMessages(['numbers.pattern' => $problem]);
        }

        Setting::saveGroup('accounts', [
            'registration' => $data['registration'],
            'notify' => array_map(intval(...), $data['notify'] ?? []),
            'emails' => Addresses::parse($data['emails'] ?? null, 'emails'),
            'copies' => Addresses::parse($data['copies'] ?? null, 'copies'),
            'questions' => $questions,
            'messages' => array_filter(array_intersect_key(($data['messages'] ?? []) + (Registration::settings()['messages'] ?? []), array_flip(SignupMessages::KEYS)), filled(...)),
            'numbers' => ['on' => ! empty($numbers['on']), 'pattern' => (string) $numbers['pattern'], 'start' => (int) ($numbers['start'] ?: 1), 'when' => $numbers['when']],
        ] + (isset($data['duplicates']) ? ['duplicates' => [
            // Nothing ticked sends no list at all, and means nothing is compared.
            'compare' => array_values(array_intersect($data['duplicates']['compare'] ?? [], ['name', 'email', ...array_column($questions, 'key')])),
            'ignore' => trim((string) ($data['duplicates']['ignore'] ?? '')),
        ]] : ['duplicates' => Setting::group('accounts')['duplicates'] ?? null]));
        Notice::success(__('Saved'));

        if ($data['registration'] !== 'closed' && ! MailConfig::ready()) {
            Notice::stay(__('Email is not set up yet'), __('Nobody can confirm a sign-up until it is. Set it up under Mail.'));
        }

        return back();
    }

    public function savePayPal(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', 'string', 'max:255'],
            'secret' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', 'in:sandbox,live'],
        ]);

        if (blank($data['secret'] ?? null)) {
            $data['secret'] = Setting::group('paypal')['secret'] ?? null;
        }

        Setting::saveGroup('paypal', $data);
        Notice::success(__('Saved'));

        return back();
    }

    public function checkPayPal(PayPal $paypal)
    {
        try {
            $paypal->token();
            Notice::success(__('PayPal accepts these keys.'));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('PayPal did not accept these keys'), __('Check the keys, and that they match test or live.'));
        }

        return back();
    }

    public function addLanguage(Request $request)
    {
        Languages::add($request->validate(['code' => ['required', 'string']])['code']);

        return back();
    }

    public function removeLanguage(string $code)
    {
        Languages::remove($code);

        return back();
    }

    public function siteLanguage(Request $request)
    {
        Languages::useForSite($request->validate(['code' => ['required', 'string']])['code']);
        Notice::success(__('Saved'));

        return back();
    }

    public function github(Request $request)
    {
        $token = trim($request->validate(['token' => ['required', 'string', 'max:255']])['token']);

        // Only the narrow kind, which GitHub ties to chosen repositories.
        if (! str_starts_with($token, 'github_pat_')) {
            throw ValidationException::withMessages(['token' => __('Use a fine-grained token: it begins with github_pat_.')]);
        }

        if (! app(WordingContribution::class)->connect($token)) {
            throw ValidationException::withMessages(['token' => __('GitHub does not let that token write to :repository, so it was not saved.', ['repository' => config('cms.repository')])]);
        }

        Notice::success(__('Saved'));

        return back();
    }

    public function forgetGithub(WordingContribution $contribution)
    {
        $contribution->forget();
        Notice::success(__('The token is removed.'));

        return back();
    }

    public function translator(Request $request)
    {
        $data = $request->validate(['key' => ['nullable', 'string', 'max:255'], 'model' => ['required', 'string', 'max:255']]);

        Setting::saveGroup('translator', [
            'key' => filled($data['key'] ?? null) ? $data['key'] : (Setting::group('translator')['key'] ?? null),
            'model' => $data['model'],
        ]);
        Notice::success(__('Saved'));

        return back();
    }

    public function checkUpdates()
    {
        Cache::forget('latest-release');

        return back();
    }

    public function update()
    {
        try {
            SelfUpdate::install();
            Cache::forget('latest-release');
            Notice::stay(__('Updated'));

            // A full load, so the next request runs the new code and database changes.
            return Inertia::location(url('/admin/settings?tab=updates'));
        } catch (Throwable $e) {
            report($e);
            Notice::error(__('Not updated'), $e->getMessage());

            return back();
        }
    }

    /** @return array<string, mixed> */
    private function mailValues(): array
    {
        $saved = Setting::group('mail');
        unset($saved['password']);

        return $saved + ['host' => '', 'port' => 587, 'username' => '', 'password' => '', 'from_address' => '', 'from_name' => config('app.name')];
    }

    /** Asks GitHub at most every ten minutes, so opening Settings stays quick. */
    private function release(): array
    {
        $installed = SelfUpdate::installed();

        try {
            $latest = Cache::remember('latest-release', 600, fn () => SelfUpdate::latest()['version']);

            return ['installed' => substr((string) $installed, 0, 7), 'latest' => substr($latest, 0, 7), 'available' => $latest !== $installed, 'problem' => null];
        } catch (Throwable $e) {
            report($e);

            return ['installed' => substr((string) $installed, 0, 7), 'latest' => null, 'available' => false, 'problem' => __('Could not check for updates:').' '.$e->getMessage()];
        }
    }
}
