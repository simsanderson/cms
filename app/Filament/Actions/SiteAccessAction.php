<?php

namespace App\Filament\Actions;

use App\Enums\Role;
use App\Models\Circle;
use App\Models\ConnectedSite;
use App\Models\SiteGrant;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Illuminate\Support\Facades\DB;

/** Lets the owner say which connected sites an admin may manage: all, some circles, some sites. */
class SiteAccessAction
{
    public static function make(): Action
    {
        return Action::make('siteAccess')
            ->label(__('Site access'))
            ->icon('heroicon-o-key')
            // The owner already reaches everything; only admins can use connected sites at all.
            ->visible(fn (User $record) => auth()->user()->role === Role::Owner
                && auth()->user()->hasTwoStepSignIn()
                && $record->role === Role::Admin)
            ->fillForm(fn (User $record) => [
                'all_sites' => $record->siteGrants()->where('all_sites', true)->exists(),
                'circles' => $record->siteGrants()->whereNotNull('circle_id')->pluck('circle_id')->all(),
                'sites' => $record->siteGrants()->whereNotNull('connected_site_id')->pluck('connected_site_id')->all(),
            ])
            ->schema([
                Toggle::make('all_sites')->label(__('Every connected site'))->live(),
                Select::make('circles')->label(__('Circles'))->multiple()->options(fn () => Circle::pluck('name', 'id'))
                    ->hidden(fn (callable $get) => $get('all_sites')),
                Select::make('sites')->label(__('Sites'))->multiple()->options(fn () => ConnectedSite::pluck('name', 'id'))
                    ->hidden(fn (callable $get) => $get('all_sites')),
            ])
            ->action(fn (User $record, array $data) => static::save($record, $data));
    }

    /** @param array{all_sites?: bool, circles?: array<int>, sites?: array<int>} $data */
    public static function save(User $user, array $data): void
    {
        $grants = ! empty($data['all_sites'])
            ? [['all_sites' => true]]
            : [
                ...array_map(fn ($id) => ['circle_id' => $id], $data['circles'] ?? []),
                ...array_map(fn ($id) => ['connected_site_id' => $id], $data['sites'] ?? []),
            ];

        DB::transaction(function () use ($user, $grants) {
            SiteGrant::where('user_id', $user->id)->delete();

            foreach ($grants as $grant) {
                SiteGrant::create(['user_id' => $user->id] + $grant);
            }
        });
    }
}
