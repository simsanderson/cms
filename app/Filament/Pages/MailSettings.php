<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Models\Setting;
use App\Services\MailConfig;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Mail;
use Throwable;

class MailSettings extends Page
{
    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-envelope';

    protected static string|\UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 1;

    protected static ?string $title = 'Mail';

    /** @var array<string, mixed> */
    public array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->role === Role::Owner;
    }

    public function mount(): void
    {
        $saved = Setting::group('mail');
        unset($saved['password']);

        $this->form->fill($saved + ['port' => 587, 'from_name' => config('app.name')]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            TextInput::make('host')->label('SMTP server')->required(),
            TextInput::make('port')->numeric()->required(),
            TextInput::make('username'),
            TextInput::make('password')->password()
                ->helperText('Leave empty to keep the saved password.'),
            TextInput::make('from_address')->label('Send from (email)')->email()->required(),
            TextInput::make('from_name')->label('Send from (name)')->required(),
        ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([
                    Action::make('save')->submit('save'),
                    Action::make('test')->label('Send a test email to me')->color('gray')->action('sendTest'),
                ])]),
        ]);
    }

    public function save(): void
    {
        $values = $this->form->getState();

        if (blank($values['password'] ?? null)) {
            $values['password'] = Setting::group('mail')['password'] ?? null;
        }

        Setting::saveGroup('mail', $values);
        MailConfig::apply();

        Notification::make()->title('Mail settings saved')->success()->send();
    }

    /** Saves first, so the test uses what is on the screen. */
    public function sendTest(): void
    {
        $this->save();

        try {
            $to = auth()->user()->email;
            Mail::raw('Mail from '.config('app.name').' is working.', fn ($m) => $m->to($to)->subject('Test email'));
            Notification::make()->title("Test email sent to $to")->success()->send();
        } catch (Throwable $e) {
            Notification::make()->title('The test email was not sent')->body($e->getMessage())->danger()->persistent()->send();
        }
    }
}
