<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Collection;

/** Who the site has chosen to hear of each kind of thing staff are told about. */
class Told
{
    public const KINDS = ['applications', 'questions', 'marking', 'payments'];

    /**
     * Where the site has chosen nobody, everyone who may act on it hears.
     *
     * @param  Collection  $may  everyone who may act on it
     * @return array{0: Collection, 1: array<string>} accounts, and other email addresses
     */
    public static function who(string $kind, Collection $may): array
    {
        $saved = Setting::group('told')[$kind] ?? [];
        $emails = $saved['emails'] ?? [];
        // Only those of the chosen who may still act on it.
        $chosen = $may->whereIn('id', $saved['notify'] ?? [])->values();

        return $chosen->isEmpty() && ! $emails ? [$may->values(), []] : [$chosen, $emails];
    }
}
