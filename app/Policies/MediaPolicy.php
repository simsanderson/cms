<?php

namespace App\Policies;

use App\Models\User;

/** Whoever edits content looks after the media library. */
class MediaPolicy
{
    public function before(User $user): bool
    {
        return $user->role->editsContent();
    }

    public function viewAny(User $user): bool
    {
        return false;
    }

    public function view(User $user): bool
    {
        return false;
    }

    public function create(User $user): bool
    {
        return false;
    }

    public function update(User $user): bool
    {
        return false;
    }

    public function delete(User $user): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
