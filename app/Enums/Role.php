<?php

namespace App\Enums;

/** Staff roles on this site. Member levels (free, student, ...) are separate and editable. */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    case Instructor = 'instructor';
    // Writes on their own blog and nothing else.
    case Writer = 'writer';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Admin => __('Admin'),
            self::Editor => __('Editor'),
            self::Instructor => __('Instructor'),
            self::Writer => __('Writer'),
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
