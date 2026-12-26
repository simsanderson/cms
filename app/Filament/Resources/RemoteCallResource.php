<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Enums\Role;
use App\Filament\Resources\RemoteCallResource\Pages\ListRemoteCalls;
use App\Models\RemoteCall;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RemoteCallResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = RemoteCall::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-clipboard-document-list';

    protected static string|\UnitEnum|null $navigationGroup = 'Connected sites';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('remote call');
    }

    public static function getPluralModelLabel(): string
    {
        return __('activity');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === Role::Owner && $user->hasTwoStepSignIn();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('created_at')->since()->label(__('When')),
                TextColumn::make('site_name')->label(__('From site'))->searchable(),
                TextColumn::make('actor')->label(__('Who (as that site reports)'))->placeholder(__('The site itself'))->searchable(),
                TextColumn::make('method')->label(__('Method'))->badge(),
                TextColumn::make('path')->label(__('Path')),
                TextColumn::make('status')->label(__('Status')),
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
