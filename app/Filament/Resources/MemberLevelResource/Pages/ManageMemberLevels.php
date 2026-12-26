<?php

namespace App\Filament\Resources\MemberLevelResource\Pages;

use App\Filament\Resources\MemberLevelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageMemberLevels extends ManageRecords
{
    protected static string $resource = MemberLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
