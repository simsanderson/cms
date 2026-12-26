<?php

namespace App\Filament;

use Awcodes\Curator\Components\Forms\CuratorPicker;
use Awcodes\Curator\Components\Forms\RichEditor\AttachCuratorMediaPlugin;
use Filament\Forms\Components\RichEditor;

/** The fields pages and posts share. */
class ContentFields
{
    public static function body(): RichEditor
    {
        // Pictures come from the media library, so they are kept in one place.
        return RichEditor::make('body')->label(__('Body'))
            ->plugins([AttachCuratorMediaPlugin::make()])
            ->disableToolbarButtons(['attachFiles'])
            ->enableToolbarButtons([['attachCuratorMedia']]);
    }

    public static function image(): CuratorPicker
    {
        return CuratorPicker::make('image_id')->label(__('Main image'))->buttonLabel(__('Choose image'))
            ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif']);
    }
}
