<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Filament\Resources\GroupResource\Pages\ManageGroups;
use App\Models\Group;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class GroupResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = Group::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-building-library';

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('group');
    }

    public static function getPluralModelLabel(): string
    {
        return __('groups');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->managesUsers();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(160),
            Select::make('member_level_id')->relationship('memberLevel', 'name')->label(__('Member level')),
            Select::make('users')->relationship('users', 'name')->multiple()->preload()->label(__('People')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('users_count')->counts('users')->label(__('People')),
                TextColumn::make('memberLevel.name')->label(__('Member level')),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageGroups::route('/')];
    }
}
