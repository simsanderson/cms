<?php

namespace App\Enums;

/** Staff roles on this site. Member levels (free, student, ...) are separate and editable. */
enum Role: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Editor = 'editor';
    // Jobs with their own part of the admin. A person may hold several.
    case Principal = 'principal';
    case Secretary = 'secretary';
    case Instructor = 'instructor';
    case Bursar = 'bursar';
    case StoreManager = 'store_manager';
    case DormSupervisor = 'dorm_supervisor';
    // Writes on their own blog and nothing else.
    case Writer = 'writer';
    case Member = 'member';

    public function label(): string
    {
        return match ($this) {
            self::Owner => __('Owner'),
            self::Admin => __('Admin'),
            self::Editor => __('Editor'),
            self::Principal => __('Principal'),
            self::Secretary => __('Secretary'),
            self::Instructor => __('Teacher'),
            self::Bursar => __('Bursar'),
            self::StoreManager => __('Store manager'),
            self::DormSupervisor => __('Dorm supervisor'),
            self::Writer => __('Writer'),
            self::Member => __('Member'),
        };
    }

    /** @return list<self> the jobs that can be held on top of a main role */
    public static function jobs(): array
    {
        return [self::Principal, self::Secretary, self::Instructor, self::Bursar, self::StoreManager, self::DormSupervisor];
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
