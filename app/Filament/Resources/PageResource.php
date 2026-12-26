<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PageResource\Pages\CreatePage;
use App\Filament\Resources\PageResource\Pages\EditPage;
use App\Filament\Resources\PageResource\Pages\ListPages;
use App\Models\Page;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class PageResource extends Resource
{
    protected static ?string $model = Page::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 1;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->editsContent();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')->required()->maxLength(200)
                ->live(onBlur: true)
                // Suggest an address from the title, never overwriting one already there.
                ->afterStateUpdated(function (?string $state, callable $get, callable $set) {
                    if (blank($get('slug'))) {
                        $set('slug', Str::slug((string) $state));
                    }
                }),
            TextInput::make('slug')->label('Address')->prefix('/')->required()->maxLength(200)
                ->unique(ignoreRecord: true)
                ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->notIn(Page::RESERVED)
                ->helperText('Small letters, numbers and dashes.'),
            // No uploads until the media library exists.
            RichEditor::make('body')->disableToolbarButtons(['attachFiles']),
            Toggle::make('published')->helperText('Off keeps it a draft.'),
            Toggle::make('is_home')->label('Use as the home page'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->searchable()->sortable(),
                TextColumn::make('slug')->label('Address')->prefix('/'),
                IconColumn::make('published')->boolean(),
                IconColumn::make('is_home')->label('Home')->boolean(),
                TextColumn::make('updated_at')->since()->label('Changed'),
            ])
            ->defaultSort('title')
            ->recordActions([
                Action::make('view')->icon('heroicon-o-eye')
                    ->url(fn (Page $record) => url($record->slug), shouldOpenInNewTab: true),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPages::route('/'),
            'create' => CreatePage::route('/create'),
            'edit' => EditPage::route('/{record}/edit'),
        ];
    }
}
