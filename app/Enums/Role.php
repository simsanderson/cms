<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/** Staff roles on this site. Member levels (free, student, ...) are separate and editable. */
enum Role: string implements HasLabel
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Instructor = 'instructor';
    case Member = 'member';

    public function getLabel(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Admin => __('Admin'),
            self::Editor => __('Editor'),
            self::Instructor => __('Instructor'),
            self::Member => __('Member'),
        };
    }

    public function isStaff(): bool
    {
        return $this !== self::Member;
    }

    public function editsContent(): bool
    {
        return in_array($this, [self::Owner, self::Admin, self::Editor], true);
    }

    public function managesUsers(): bool
    {
        return $this === self::Owner || $this === self::Admin;
    }
}
