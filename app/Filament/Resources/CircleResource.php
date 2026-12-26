<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Filament\Resources\CircleResource\Pages\ManageCircles;
use App\Models\Circle;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use App\Enums\Role;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;

class CircleResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = Circle::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-user-group';

    protected static string|\UnitEnum|null $navigationGroup = 'Connected sites';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('circle');
    }

    public static function getPluralModelLabel(): string
    {
        return __('circles');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user?->role === Role::Owner && $user->hasTwoStepSignIn();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(80)->unique(ignoreRecord: true),
            Select::make('sites')->label(__('Sites'))->relationship('sites', 'name')->multiple()->preload(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name')),
                TextColumn::make('sites.name')->label(__('Sites'))->badge(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCircles::route('/')];
    }
}
