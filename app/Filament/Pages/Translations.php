<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Filament\TranslatedNavigation;
use App\Models\Setting;
use App\Models\Translation;
use App\Services\Languages;
use App\Services\MachineTranslator;
use App\Services\StringCatalog;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Pagination\LengthAwarePaginator;
use Throwable;

/** Every string the site shows, with its wording in each language. */
class Translations extends Page implements HasTable
{
    use InteractsWithTable;
    use TranslatedNavigation;

    /** Most strings one click sends away, to stay inside a web request. */
    private const PER_CLICK = 160;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-language';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 3;

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->role->managesUsers();
    }

    public static function getNavigationLabel(): string
    {
        return __('Translations');
    }

    public function getTitle(): string
    {
        return __('Translations');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->records(function (?string $search, ?array $filters, int $page, int $recordsPerPage) {
                $locale = $filters['language']['value'] ?? null ?: array_key_first(Languages::others()) ?? 'en';
                $status = $filters['status']['value'] ?? null;
                $source = $filters['source']['value'] ?? null;

                $rows = collect(app(StringCatalog::class)->in($locale))
                    ->map(fn (array $row, string $key) => ['key' => $key, 'locale' => $locale] + $row)
                    ->when($status, fn ($c) => $c->where('status', $status))
                    ->when($source, fn ($c) => $c->where('source', $source))
                    ->when(filled($search), fn ($c) => $c->filter(fn (array $row) => mb_stripos($row['english'].' '.$row['value'], $search) !== false))
                    ->sortBy(fn (array $row) => [$row['source'] === 'software', mb_strtolower($row['english'])])
                    ->keyBy(fn (array $row) => sha1($row['key']));

                return new LengthAwarePaginator($rows->forPage($page, $recordsPerPage), $rows->count(), $recordsPerPage, $page);
            })
            ->columns([
                TextColumn::make('english')->label(__('English'))->wrap()->searchable(),
                TextColumn::make('value')->label(__('Translation'))->wrap()->placeholder(__('Not translated')),
                TextColumn::make('status')->label(__('Status'))->badge()
                    ->formatStateUsing(fn (string $state) => $this->statuses()[$state])
                    ->color(fn (string $state) => ['done' => 'success', 'missing' => 'danger', 'outdated' => 'warning'][$state]),
            ])
            ->filters([
                SelectFilter::make('language')->label(__('Language'))->options(fn () => Languages::all())
                    ->default(array_key_first(Languages::others()) ?? 'en')->selectablePlaceholder(false),
                SelectFilter::make('status')->label(__('Status'))->options($this->statuses()),
                SelectFilter::make('source')->label(__('From'))->options([
                    'site' => __('This site'), 'software' => __('Admin software'), 'added' => __('Added by hand'),
                ]),
            ])
            ->recordActions([$this->editAction()]);
    }

    /** @return array<string, string> */
    private function statuses(): array
    {
        return ['done' => __('Done'), 'missing' => __('Missing'), 'outdated' => __('English changed')];
    }

    /** English and every language side by side, with a button to fill the others from the English. */
    private function editAction(): Action
    {
        return Action::make('edit')->label(__('Edit'))->icon('heroicon-o-pencil-square')
            ->fillForm(function (array $record) {
                $data = ['en' => $record['english']];

                foreach (array_keys(Languages::others()) as $code) {
                    $data[$code] = app(StringCatalog::class)->in($code)[$record['key']]['value'] ?? null;
                }

                return $data;
            })
            ->schema(fn () => [
                Textarea::make('en')->label('English')->required()->rows(2),
                Actions::make([
                    Action::make('translate')->label(__('Translate from English'))->icon('heroicon-o-sparkles')
                        ->visible(fn () => Languages::others() !== [])
                        ->action(function (Get $get, Set $set) {
                            $this->guard(function () use ($get, $set) {
                                $english = (string) $get('en');

                                foreach (array_keys(Languages::others()) as $code) {
                                    $set($code, app(MachineTranslator::class)->preview($english, $code) ?? $get($code));
                                }
                            });
                        }),
                ]),
                ...collect(Languages::others())
                    ->map(fn (string $name, string $code) => Textarea::make($code)->label($name)->rows(2))
                    ->values()->all(),
            ])
            ->action(function (array $data, array $record) {
                $this->saveString($record['key'], $data);
                Notification::make()->success()->title(__('Saved'))->send();
            });
    }

    /** @param array<string, ?string> $data wording by language code */
    public function saveString(string $key, array $data): void
    {
        $catalog = app(StringCatalog::class);
        $english = trim((string) $data['en']);

        if ($english !== ($catalog->all()[$key]['english'] ?? null)) {
            Translation::put('en', $key, $english);
        }

        foreach (array_keys(Languages::others()) as $code) {
            $before = $catalog->in($code)[$key] ?? null;
            $value = $data[$code] ?? null;

            // Saving unchanged wording still confirms it against the current English.
            if (filled($value) && ($value !== ($before['value'] ?? null) || ($before['status'] ?? null) === 'outdated')) {
                Translation::put($code, $key, $value, $english);
            }
        }
    }

    public function translateMissing(): void
    {
        $this->guard(function () {
            $budget = self::PER_CLICK;
            $saved = $left = 0;

            foreach (array_keys(Languages::others()) as $code) {
                $waiting = collect(app(StringCatalog::class)->in($code))->where('status', '!=', 'done')->map(fn ($s) => $s['english'])->all();
                $batch = array_slice($waiting, 0, $budget, true);
                $done = $batch ? app(MachineTranslator::class)->translate($batch, $code) : 0;

                $saved += $done;
                $budget -= count($batch);
                $left += count($waiting) - $done;
            }

            Notification::make()->success()->persistent()
                ->title(__(':saved translated, :left still to do', ['saved' => $saved, 'left' => $left]))->send();
        });
    }

    private function guard(\Closure $work): void
    {
        set_time_limit(180);

        try {
            $work();
        } catch (Throwable $e) {
            report($e);
            Notification::make()->danger()->persistent()->title(__('Not translated'))->body($e->getMessage())->send();
        }
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('translateMissing')->label(__('Translate what is missing'))->icon('heroicon-o-sparkles')
                ->visible(fn () => Languages::others() !== [])
                ->action(fn () => $this->translateMissing()),
            Action::make('addLanguage')->label(__('Add language'))->color('gray')
                ->schema([
                    Select::make('code')->label(__('Language'))->required()->searchable()
                        ->options(fn () => array_diff_key(Languages::AVAILABLE, Languages::all())),
                ])
                ->action(function (array $data) {
                    Languages::add($data['code']);
                    $this->redirect(static::getUrl());
                }),
            Action::make('removeLanguage')->label(__('Remove language'))->color('gray')
                ->visible(fn () => Languages::others() !== [])
                ->schema([Select::make('code')->label(__('Language'))->required()->options(fn () => Languages::others())])
                ->modalDescription(__('Its translations are kept, and come back if you add it again.'))
                ->action(function (array $data) {
                    Languages::remove($data['code']);
                    $this->redirect(static::getUrl());
                }),
            Action::make('addString')->label(__('Add string'))->color('gray')
                ->schema([Textarea::make('english')->label('English')->required()->rows(2)])
                ->action(function (array $data) {
                    Translation::put('en', trim($data['english']), trim($data['english']));
                    Notification::make()->success()->title(__('Saved'))->send();
                }),
            Action::make('service')->label(__('Translation service'))->color('gray')
                ->visible(fn () => auth()->user()->role === Role::Owner)
                ->fillForm(fn () => ['model' => Setting::group('translator')['model'] ?? MachineTranslator::DEFAULT_MODEL])
                ->schema([
                    TextInput::make('key')->label(__('OpenRouter key'))->password()
                        ->helperText(__('Leave empty to keep the saved key.')),
                    TextInput::make('model')->label(__('Model'))->required(),
                ])
                ->action(function (array $data) {
                    Setting::saveGroup('translator', [
                        'key' => filled($data['key'] ?? null) ? $data['key'] : (Setting::group('translator')['key'] ?? null),
                        'model' => $data['model'],
                    ]);
                    Notification::make()->success()->title(__('Saved'))->send();
                }),
        ];
    }
}
