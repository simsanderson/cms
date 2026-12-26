<?php

namespace App\Filament\Resources;

use App\Enums\Role;
use App\Filament\Resources\RemoteCallResource\Pages\ListRemoteCalls;
use App\Models\RemoteCall;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RemoteCallResource extends Resource
{
    protected static ?string $model = RemoteCall::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Connected sites';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Activity';

    protected static ?string $modelLabel = 'remote call';

    protected static ?string $pluralModelLabel = 'activity';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === Role::Owner && $user->hasTwoStepSignIn();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->since()->label('When'),
                TextColumn::make('site_name')->label('From site')->searchable(),
                TextColumn::make('actor')->label('Who (as that site reports)')->placeholder('The site itself')->searchable(),
                TextColumn::make('method')->badge(),
                TextColumn::make('path'),
                TextColumn::make('status'),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListRemoteCalls::route('/')];
    }
}
