<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Filament\Actions\SiteAccessAction;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\User;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Enums\Role;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class UserResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = User::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-users';

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('user');
    }

    public static function getPluralModelLabel(): string
    {
        return __('users');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->managesUsers();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(120),
            TextInput::make('email')->label(__('Email'))->email()->required()->maxLength(255)->unique(ignoreRecord: true),
            TextInput::make('password')->label(__('Password'))->password()->minLength(12)
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state)),
            // Only an owner can make another owner.
            Select::make('role')->label(__('Role'))->required()->default(Role::Member->value)
                ->options(fn () => collect(Role::cases())
                    ->reject(fn (Role $r) => $r === Role::Owner && auth()->user()->role !== Role::Owner)
                    ->mapWithKeys(fn (Role $r) => [$r->value => $r->getLabel()])),
            Select::make('member_level_id')->relationship('memberLevel', 'name')->label(__('Member level')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('email')->label(__('Email'))->searchable(),
                TextColumn::make('role')->label(__('Role'))->badge(),
                TextColumn::make('memberLevel.name')->label(__('Member level')),
            ])
            ->recordActions([SiteAccessAction::make(), EditAction::make(), DeleteAction::make()]);
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->role === Role::Owner || $record->role !== Role::Owner;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && ! $record->is(auth()->user());
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
