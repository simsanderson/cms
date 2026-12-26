<?php

namespace App\Filament\Resources;

use App\Filament\TranslatedNavigation;
use Awcodes\Curator\Resources\Media\MediaResource as CuratorMediaResource;

class MediaResource extends CuratorMediaResource
{
    use TranslatedNavigation;

    protected static string|\UnitEnum|null $navigationGroup = 'Content';

    public static function getModelLabel(): string
    {
        return __('file');
    }

    public static function getPluralModelLabel(): string
    {
        return __('media');
    }

    public static function getNavigationLabel(): string
    {
        return __('Media');
    }
}
