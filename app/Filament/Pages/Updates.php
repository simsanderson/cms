<?php

namespace App\Filament\Pages;

use App\Filament\TranslatedNavigation;
use App\Enums\Role;
use App\Services\SelfUpdate;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Throwable;

class Updates extends Page
{
    use TranslatedNavigation;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 9;

    protected string $view = 'filament.pages.updates';

    public ?string $latest = null;

    public ?string $problem = null;

    public static function getNavigationLabel(): string
    {
        return __('Updates');
    }

    public function getTitle(): string
    {
        return __('Updates');
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->role === Role::Owner;
    }

    public function mount(): void
    {
        $this->check();
    }

    public function check(): void
    {
        try {
            $this->latest = SelfUpdate::latest()['version'];
            $this->problem = null;
        } catch (Throwable $e) {
            report($e);
            $this->latest = null;
            $this->problem = __('Could not check for updates:').' '.$e->getMessage();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('check')->label(__('Check again'))->color('gray')->action(fn () => $this->check()),
            Action::make('install')->label(__('Update now'))
                ->visible(fn () => $this->latest !== null && $this->latest !== SelfUpdate::installed())
                ->requiresConfirmation()
                ->modalDescription(__('This replaces the program files. Your settings, database and uploads are kept. A MySQL database is not backed up here, so back it up in your host panel first.'))
                ->action(function () {
                    try {
                        SelfUpdate::install();
                        Notification::make()->success()->title(__('Updated'))->persistent()->send();
                        // A full reload, so the next request runs the new code and database changes.
                        $this->redirect(static::getUrl());
                    } catch (Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title(__('Not updated'))->body($e->getMessage())->persistent()->send();
                    }
                }),
        ];
    }
}
