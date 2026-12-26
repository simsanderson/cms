<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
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
    use TranslatedNavigation;

    protected static ?string $model = Page::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|\UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('page');
    }

    public static function getPluralModelLabel(): string
    {
        return __('pages');
    }

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->editsContent();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            TextInput::make('title')->label(__('Title'))->required()->maxLength(200)
                ->live(onBlur: true)
                // Suggest an address from the title, never overwriting one already there.
                ->afterStateUpdated(function (?string $state, callable $get, callable $set) {
                    if (blank($get('slug'))) {
                        $set('slug', Str::slug((string) $state));
                    }
                }),
            TextInput::make('slug')->label(__('Address'))->prefix('/')->required()->maxLength(200)
                ->unique(ignoreRecord: true)
                ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->notIn(Page::RESERVED)
                ->helperText(__('Small letters, numbers and dashes.')),
            // No uploads until the media library exists.
            RichEditor::make('body')->label(__('Body'))->disableToolbarButtons(['attachFiles']),
            Toggle::make('published')->label(__('Published'))->helperText(__('Off keeps it a draft.')),
            Toggle::make('is_home')->label(__('Use as the home page')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable()->sortable(),
                TextColumn::make('slug')->label(__('Address'))->prefix('/'),
                IconColumn::make('published')->label(__('Published'))->boolean(),
                IconColumn::make('is_home')->label(__('Home'))->boolean(),
                TextColumn::make('updated_at')->since()->label(__('Changed')),
            ])
            ->defaultSort('title')
            ->recordActions([
                Action::make('view')->label(__('View'))->icon('heroicon-o-eye')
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
