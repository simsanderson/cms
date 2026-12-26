<?php

namespace App\Filament\Resources\ConnectedSiteResource\Pages;

use App\Filament\Resources\ConnectedSiteResource;
use App\Enums\Role;
use App\Services\SiteConnector;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageConnectedSites extends ManageRecords
{
    protected static string $resource = ConnectedSiteResource::class;

    protected function getHeaderActions(): array
    {
        $owner = fn () => auth()->user()->role === Role::Owner;

        return [
            Action::make('code')->label(__('Show a connection code'))->color('gray')->visible($owner)
                ->action(function (SiteConnector $connector) {
                    Notification::make()->persistent()
                        ->title(__('Connection code: :code', ['code' => $connector->issueCode()]))
                        ->body(__('Enter it on the other site. It works once, for :minutes minutes.', ['minutes' => SiteConnector::CODE_MINUTES]))
                        ->send();
                }),
            Action::make('connect')->label(__('Connect a site'))->visible($owner)
                ->schema([
                    TextInput::make('url')->label(__('Site address'))->url()->required()->placeholder('https://'),
                    TextInput::make('code')->label(__('Connection code from that site'))->required(),
                ])
                ->action(function (array $data, SiteConnector $connector) {
                    try {
                        $site = $connector->connect($data['url'], $data['code']);
                        Notification::make()->success()->title(__('Connected to :name', ['name' => $site->name]))->send();
                    } catch (\Throwable $e) {
                        report($e);
                        Notification::make()->danger()->title(__('Could not connect'))->body($e->getMessage())->send();
                    }
                }),
        ];
    }
}
