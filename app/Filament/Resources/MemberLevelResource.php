<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use App\Filament\Resources\MemberLevelResource\Pages\ManageMemberLevels;
use App\Models\MemberLevel;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Forms\Components\TextInput;

class MemberLevelResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = MemberLevel::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-identification';

    protected static string|\UnitEnum|null $navigationGroup = 'People';

    protected static ?int $navigationSort = 3;

    public static function getModelLabel(): string
    {
        return __('member level');
    }

    public static function getPluralModelLabel(): string
    {
        return __('member levels');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->managesUsers();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(__('Name'))->required()->maxLength(80)->unique(ignoreRecord: true),
            TextInput::make('rank')->label(__('Rank'))->numeric()->minValue(0)->default(0)->helperText(__('A higher rank can see everything a lower rank can.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name')),
                TextColumn::make('rank')->label(__('Rank'))->sortable(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageMemberLevels::route('/')];
    }
}
