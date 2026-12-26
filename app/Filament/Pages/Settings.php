<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Mail\SiteNotice;
use App\Models\PushSubscription;
use App\Models\Setting;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\MailConfig;
use App\Services\Notifier;
use App\Services\SelfUpdate;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Every setting on one screen. A new setting goes in a tab here. Each tab shows only to those
 * who may use it, and each action checks that again, since a hidden tab protects nothing by itself.
 * The menu link is drawn at the foot of the sidebar by the panel provider.
 */
class Settings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-cog-6-tooth';

    protected static bool $shouldRegisterNavigation = false;

    /** @var array<string, mixed> */
    public array $mail = [];

    public ?string $latest = null;

    public ?string $problem = null;

    public function getTitle(): string
    {
        return __('Settings');
    }

    private static function isOwner(): bool
    {
        return auth()->user()?->role === Role::Owner;
    }

    private static function managesSite(): bool
    {
        return (bool) auth()->user()?->role->managesUsers();
    }

    public function mount(): void
    {
        if (! static::isOwner()) {
            return;
        }

        $saved = Setting::group('mail');
        unset($saved['password']);
        $this->mailForm->fill($saved + ['port' => 587, 'from_name' => config('app.name')]);

        $this->check();
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Tabs::make()->persistTabInQueryString()->contained(false)->tabs([
                Tab::make(__('Notifications'))->key('notifications')->icon('heroicon-o-bell')->schema([
                    View::make('filament.device-notifications'),
                    Text::make(fn () => __('Devices receiving your notifications: :count', ['count' => PushSubscription::where('user_id', auth()->id())->count()])),
                    Text::make(__('On an iPhone or iPad, install the app first; notifications work from the installed app.')),
                    Actions::make([$this->testNotificationAction()]),
                ]),
                Tab::make(__('Mail'))->key('mail')->icon('heroicon-o-envelope')->visible(static::isOwner())->schema([
                    Form::make([EmbeddedSchema::make('mailForm')])
                        ->id('mailForm')
                        ->livewireSubmitHandler('saveMail')
                        ->footer([Actions::make([
                            Action::make('saveMail')->label(__('Save'))->submit('saveMail'),
                            $this->testMailAction(),
                        ])]),
                ]),
                Tab::make(__('Languages'))->key('languages')->icon('heroicon-o-language')->visible(static::managesSite())->schema([
                    Text::make(fn () => __('Languages on this site: :languages', ['languages' => implode(', ', Languages::all())])),
                    Text::make(__('The wording itself is edited under Translations.')),
                    Actions::make([$this->addLanguageAction(), $this->removeLanguageAction(), $this->translationServiceAction()]),
                ]),
                Tab::make(__('Updates'))->key('updates')->icon('heroicon-o-arrow-path')->visible(static::isOwner())->schema([
                    Text::make(fn () => __('Installed:').' '.(SelfUpdate::installed() ? substr(SelfUpdate::installed(), 0, 7) : __('unknown (not installed from a download)'))),
                    Text::make(fn () => $this->problem ?? __('Latest:').' '.substr((string) $this->latest, 0, 7)),
                    Text::make(fn () => $this->latest === SelfUpdate::installed() ? __('This site is up to date.') : __('An update is available.'))
                        ->visible(fn () => $this->latest !== null)->weight('bold'),
                    Actions::make([$this->checkForUpdateAction(), $this->installUpdateAction()]),
                ]),
            ]),
        ]);
    }

    // Notifications: everyone's own.

    public function testNotificationAction(): Action
    {
        return Action::make('testNotification')->label(__('Send me a test'))->color('gray')
            ->action(function (Notifier $notifier) {
                $failed = $notifier->send([auth()->user()], __('Notifications are working'), __('You will be told here when something at :site needs you.', ['site' => config('app.name')]), static::getUrl(['tab' => 'notifications']));

                $failed === []
                    ? Notification::make()->success()->title(__('Sent'))->send()
                    : Notification::make()->danger()->title(__('Not sent'))->body(implode(', ', $failed))->send();
            });
    }

    // Mail: owner only.

    public function mailForm(Schema $schema): Schema
    {
        return $schema->statePath('mail')->components([
            TextInput::make('host')->label(__('SMTP server'))->required(),
            TextInput::make('port')->label(__('Port'))->numeric()->required(),
            TextInput::make('username')->label(__('User name')),
            TextInput::make('password')->label(__('Password'))->password()
                ->helperText(__('Leave empty to keep the saved password.')),
            TextInput::make('from_address')->label(__('Send from (email)'))->email()->required(),
            TextInput::make('from_name')->label(__('Send from (name)'))->required(),
        ]);
    }

    public function saveMail(): void
    {
        abort_unless(static::isOwner(), 403);

        $values = $this->mailForm->getState();

        if (blank($values['password'] ?? null)) {
            $values['password'] = Setting::group('mail')['password'] ?? null;
        }

        Setting::saveGroup('mail', $values);
        MailConfig::apply();

        Notification::make()->title(__('Mail settings saved'))->success()->send();
    }

    public function testMailAction(): Action
    {
        return Action::make('testMail')->label(__('Send a test email to me'))->color('gray')
            ->visible(static::isOwner())
            // Saves first, so the test uses what is on the screen.
            ->action(function () {
                $this->saveMail();

                try {
                    $to = auth()->user()->email;
                    Mail::to($to)->send(new SiteNotice(__('Test email'), __('Mail from :site is working.', ['site' => config('app.name')])));
                    Notification::make()->title(__('Test email sent to :email', ['email' => $to]))->success()->send();
                } catch (Throwable $e) {
                    Notification::make()->title(__('The test email was not sent'))->body($e->getMessage())->danger()->persistent()->send();
                }
            });
    }

    // Languages: owner and admins; the paid key is the owner's.

    public function addLanguageAction(): Action
    {
        return Action::make('addLanguage')->label(__('Add language'))
            ->visible(static::managesSite())
            ->schema([
                Select::make('code')->label(__('Language'))->required()->searchable()
                    ->options(fn () => array_diff_key(Languages::AVAILABLE, Languages::all())),
            ])
            ->action(function (array $data) {
                Languages::add($data['code']);
                $this->redirect(static::getUrl(['tab' => 'languages']));
            });
    }

    public function removeLanguageAction(): Action
    {
        return Action::make('removeLanguage')->label(__('Remove language'))->color('gray')
            ->visible(fn () => static::managesSite() && Languages::others() !== [])
            ->schema([Select::make('code')->label(__('Language'))->required()->options(fn () => Languages::others())])
            ->modalDescription(__('Its translations are kept, and come back if you add it again.'))
            ->action(function (array $data) {
                Languages::remove($data['code']);
                $this->redirect(static::getUrl(['tab' => 'languages']));
            });
    }

    public function translationServiceAction(): Action
    {
        return Action::make('translationService')->label(__('Translation service'))->color('gray')
            ->visible(static::isOwner())
            ->fillForm(fn () => ['model' => Setting::group('translator')['model'] ?? MachineTranslator::DEFAULT_MODEL])
            ->schema([
                TextInput::make('key')->label(__('OpenRouter key'))->password()
                    ->helperText(__('Leave empty to keep the saved key.')),
                TextInput::make('model')->label(__('Model'))->required(),
            ])
            ->action(function (array $data) {
                Setting::saveGroup('translator', [
                    'key' => filled($data['key'] ?? null) ? $data['key'] : (Setting::group('translator')['key'] ?? null),
                    'model' => $data['model'],
                ]);
                Notification::make()->success()->title(__('Saved'))->send();
            });
    }

    // Updates: owner only.

    /** Asks GitHub at most every ten minutes, so opening Settings stays quick. */
    public function check(): void
    {
        try {
            $this->latest = Cache::remember('latest-release', 600, fn () => SelfUpdate::latest()['version']);
            $this->problem = null;
        } catch (Throwable $e) {
            report($e);
            $this->latest = null;
            $this->problem = __('Could not check for updates:').' '.$e->getMessage();
        }
    }

    public function checkForUpdateAction(): Action
    {
        return Action::make('checkForUpdate')->label(__('Check again'))->color('gray')
            ->visible(static::isOwner())
            ->action(function () {
                Cache::forget('latest-release');
                $this->check();
            });
    }

    public function installUpdateAction(): Action
    {
        return Action::make('installUpdate')->label(__('Update now'))
            ->visible(fn () => static::isOwner() && $this->latest !== null && $this->latest !== SelfUpdate::installed())
            ->requiresConfirmation()
            ->modalDescription(__('This replaces the program files. Your settings, database and uploads are kept. A MySQL database is not backed up here, so back it up in your host panel first.'))
            ->action(function () {
                try {
                    SelfUpdate::install();
                    Cache::forget('latest-release');
                    Notification::make()->success()->title(__('Updated'))->persistent()->send();
                    // A full reload, so the next request runs the new code and database changes.
                    $this->redirect(static::getUrl(['tab' => 'updates']));
                } catch (Throwable $e) {
                    report($e);
                    Notification::make()->danger()->title(__('Not updated'))->body($e->getMessage())->persistent()->send();
                }
            });
    }
}
