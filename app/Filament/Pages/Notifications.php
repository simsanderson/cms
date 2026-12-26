<?php

namespace App\Filament\Pages;

use App\Filament\TranslatedNavigation;
use App\Models\PushSubscription;
use App\Services\Notifier;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;

/** Each person's own: turn notifications on for this device, and try them. */
class Notifications extends Page
{
    use TranslatedNavigation;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-bell';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.notifications';

    public static function getNavigationLabel(): string
    {
        return __('Notifications');
    }

    public function getTitle(): string
    {
        return __('Notifications');
    }

    public function devices(): int
    {
        return PushSubscription::where('user_id', auth()->id())->count();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('enable')->label(__('Turn on for this device'))
                ->alpineClickHandler('window.cmsAskForNotifications()'),
            Action::make('test')->label(__('Send me a test'))->color('gray')
                ->action(function (Notifier $notifier) {
                    $failed = $notifier->send([auth()->user()], __('Test notification'), __('Notifications from :site are working.', ['site' => config('app.name')]), static::getUrl());

                    $failed === []
                        ? Notification::make()->success()->title(__('Sent'))->send()
                        : Notification::make()->danger()->title(__('Not sent'))->body(implode(', ', $failed))->send();
                }),
        ];
    }
}
