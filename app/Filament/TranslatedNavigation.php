<?php

namespace App\Filament;

/** Menu groups are written in English on each screen and shown in the reader's language. */
trait TranslatedNavigation
{
    public static function getNavigationGroup(): ?string
    {
        $group = static::$navigationGroup;

        return $group === null ? null : __($group);
    }
}
