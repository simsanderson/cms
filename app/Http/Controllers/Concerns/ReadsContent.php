<?php

namespace App\Http\Controllers\Concerns;

use App\Support\Audience;
use Illuminate\Database\Eloquent\Model;

trait ReadsContent
{
    /** Drafts are visible only to people who can edit them, as a preview. */
    private function mayRead(Model $record): bool
    {
        return (bool) auth()->user()?->role->editsContent()
            || ($record->published && (new Audience(auth()->user()))->allows($record->audience));
    }

    /** A draft is not there; something kept for members asks a visitor to sign in. */
    private function refuse(Model $record)
    {
        abort_unless($record->published, 404);

        // Where a membership that opens it can be joined, it is offered rather than a shut door.
        if (($levels = Audience::opening($record->audience))->isNotEmpty()) {
            return response()->view('members-only', [
                'title' => method_exists($record, 'shown') ? $record->shown('title') : $record->title,
                'excerpt' => method_exists($record, 'shown') ? $record->shown('excerpt') : $record->excerpt,
                'levels' => $levels,
            ], 403)->header('Cache-Control', 'private, no-store');
        }

        return auth()->guest() ? redirect()->guest(route('login')) : abort(403, __('This is for other members.'));
    }
}
