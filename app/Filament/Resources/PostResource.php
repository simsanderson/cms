<?php

namespace App\Filament\Resources;

use App\Filament\Resources\PostResource\Pages\CreatePost;
use App\Filament\Resources\PostResource\Pages\EditPost;
use App\Filament\Resources\PostResource\Pages\ListPosts;
use App\Filament\TranslatedNavigation;
use App\Models\Post;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class PostResource extends Resource
{
    use TranslatedNavigation;

    protected static ?string $model = Post::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-newspaper';

    protected static string|\UnitEnum|null $navigationGroup = 'Content';

    protected static ?int $navigationSort = 2;

    public static function getModelLabel(): string
    {
        return __('post');
    }

    public static function getPluralModelLabel(): string
    {
        return __('posts');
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
                ->afterStateUpdated(function (?string $state, callable $get, callable $set) {
                    if (blank($get('slug'))) {
                        $set('slug', Str::slug((string) $state));
                    }
                }),
            TextInput::make('slug')->label(__('Address'))->prefix('/blog/')->required()->maxLength(200)
                ->unique(ignoreRecord: true)
                ->regex('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->helperText(__('Small letters, numbers and dashes.')),
            Textarea::make('excerpt')->label(__('Summary'))->rows(2)->maxLength(500),
            RichEditor::make('body')->label(__('Body'))->disableToolbarButtons(['attachFiles']),
            Toggle::make('published')->label(__('Published'))->helperText(__('Off keeps it a draft.')),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable()->sortable(),
                IconColumn::make('published')->label(__('Published'))->boolean(),
                TextColumn::make('published_at')->label(__('Date'))->date()->sortable(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([
                Action::make('view')->label(__('View'))->icon('heroicon-o-eye')
                    ->url(fn (Post $record) => url('blog/'.$record->slug), shouldOpenInNewTab: true),
                EditAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPosts::route('/'),
            'create' => CreatePost::route('/create'),
            'edit' => EditPost::route('/{record}/edit'),
        ];
    }
}
