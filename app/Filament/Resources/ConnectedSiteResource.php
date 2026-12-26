<?php

namespace App\Filament\Resources;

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
    protected static ?string $model = ConnectedSite::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-globe-alt';

    protected static string|\UnitEnum|null $navigationGroup = 'Connected sites';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && $user->role->managesUsers() && $user->hasTwoStepSignIn();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->required()->maxLength(120),
            Select::make('circles')->relationship('circles', 'name')->multiple()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('url')->url(fn (ConnectedSite $record) => $record->url.'/admin', true),
                TextColumn::make('circles.name')->badge(),
                TextColumn::make('last_seen_at')->since()->label('Last contact'),
            ])
            ->recordActions([
                Action::make('check')->icon('heroicon-o-signal')->action(function (ConnectedSite $record, SiteConnector $connector) {
                    $connector->check($record)
                        ? Notification::make()->success()->title("{$record->name} answered")->send()
                        : Notification::make()->danger()->title("{$record->name} did not answer")->send();
                }),
                EditAction::make(),
                DeleteAction::make()->label('Disconnect'),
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
