<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Filament\Resources\ConnectedSiteResource\Pages\ManageConnectedSites;
use App\Models\ConnectedSite;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use App\Services\SiteConnector;
use App\Enums\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class ConnectedSiteResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = ConnectedSite::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|\UnitEnum|null $navigationGroup = 'Connected sites';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('connected site');
    }

    public static function getPluralModelLabel(): string
    {
        return __('connected sites');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->managesUsers() && $user->hasTwoStepSignIn();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            Select::make('circles')->label(__('Circles'))->relationship('circles', 'name')->multiple()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable(),
                TextColumn::make('url')->label(__('Address'))->url(fn (ConnectedSite $record) => $record->url.'/admin', true),
                TextColumn::make('circles.name')->label(__('Circles'))->badge(),
                TextColumn::make('last_seen_at')->since()->label(__('Last contact')),
            ])
            ->recordActions([
                Action::make('check')->label(__('Check'))->icon('heroicon-o-signal')->action(function (ConnectedSite $record, SiteConnector $connector) {
                    $connector->check($record)
                        ? Notification::make()->success()->title(__(':name answered', ['name' => $record->name]))->send()
                        : Notification::make()->danger()->title(__(':name did not answer', ['name' => $record->name]))->send();
                }),
                EditAction::make(),
                DeleteAction::make()->label(__('Disconnect')),
            ]);
    }

    // A person sees only the sites they were granted.
    public static function getEloquentQuery(): Builder
    {
        return auth()->user()->reachableSites();
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->role === Role::Owner;
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()->role === Role::Owner;
    }

    public static function getPages(): array
    {
        return ['index' => ManageConnectedSites::route('/')];
    }
}
