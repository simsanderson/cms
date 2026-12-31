<?php

namespace App\Services;

use App\Models\AiChange;
use App\Models\AiStep;
use App\Models\Revision;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use RuntimeException;

/**
 * Every change an AI makes goes through here, so it can be seen and taken back. Inside record()
 * each record saved or removed through its model is noted; files are changed with write() and
 * remove(). Queries that bypass models (mass update or delete, attach and sync) are not seen,
 * so nothing the AI is given may use them.
 */
class AiLog
{
    private static ?AiChange $current = null;

    /** Kept by the site itself as a result of another change. */
    private const IGNORED = [AiChange::class, AiStep::class, Revision::class];

    /**
     * @template T
     *
     * @param  Closure(): T  $do
     * @return T
     */
    public static function record(string $summary, string $source, Closure $do, ?string $model = null): mixed
    {
        // One request from a person is one change, however it is put together inside.
        if (self::$current) {
            return $do();
        }

        self::$current = AiChange::create(['summary' => mb_substr($summary, 0, 300), 'source' => $source, 'model' => $model, 'user_id' => auth()->id()]);

        try {
            return $do();
        } finally {
            // What was done before a failure stays listed, so it can be undone too.
            $change = self::$current;
            self::$current = null;

            if (! $change->steps()->exists()) {
                $change->delete();
            }
        }
    }

    /**
     * Something done to people or orders on the owner's yes: listed with the rest, though an email
     * sent or an order cancelled cannot be taken back from here.
     */
    public static function did(string $what, string $source, Closure $do, ?string $model = null): void
    {
        $do();
        AiChange::create(['summary' => mb_substr($what, 0, 300), 'source' => $source, 'model' => $model, 'user_id' => auth()->id()])
            ->steps()->create(['type' => 'did', 'target' => mb_substr($what, 0, 300)]);
    }

    /** As record(), adding to an entry already there: one request can take several visits. */
    public static function into(AiChange $change, Closure $do): mixed
    {
        $before = self::$current;
        self::$current = $change;

        try {
            return $do();
        } finally {
            self::$current = $before;
        }
    }

    /** Called for every model event; does nothing outside record(). */
    public static function note(string $event, Model $record): void
    {
        if (! self::$current || in_array($record::class, self::IGNORED, true)) {
            return;
        }

        $before = $event === 'created' ? null : $record->getRawOriginal();
        $after = $event === 'deleted' ? null : $record->getAttributes();

        // Into the trash is a change to the record, taken back by putting its own values in again.
        if ($event === 'deleted' && method_exists($record, 'isForceDeleting') && ! $record->isForceDeleting()) {
            $after = $record->getAttributes();
            $before = ['deleted_at' => null] + $before;
            $before = (isset($before['slug']) ? ['slug' => $record::addressBefore($before['slug'])] : []) + $before;
        }

        if ($event === 'updated' && ! $record->wasChanged()) {
            return;
        }

        self::step('record', $record::class, (string) $record->getKey(),
            $before === null ? null : self::pack($before), $after === null ? null : self::pack($after));
    }

    /** Puts contents in a file of the site, keeping what was there. */
    public static function write(string $path, string $contents): void
    {
        $full = self::full($path);
        $before = is_file($full) ? file_get_contents($full) : null;
        File::ensureDirectoryExists(dirname($full));
        file_put_contents($full, $contents);
        self::step('file', $path, null, $before === null ? null : self::seal($before), self::seal($contents));
    }

    public static function remove(string $path): void
    {
        $full = self::full($path);

        if (! is_file($full)) {
            return;
        }

        $before = file_get_contents($full);
        unlink($full);
        self::step('file', $path, null, self::seal($before), null);
    }

    /**
     * Takes a change back, newest step first. Anything altered since the AI left it is skipped,
     * unless told to put it back regardless.
     *
     * @return array{undone: int, skipped: int}
     */
    public static function undo(AiChange $change, bool $regardless = false): array
    {
        $undone = $skipped = 0;

        foreach ($change->steps()->where('type', '!=', 'did')->whereNull('undone_at')->latest('id')->get() as $step) {
            try {
                $done = $step->type === 'file' ? self::undoFile($step, $regardless) : self::undoRecord($step, $regardless);
            } catch (\Throwable $e) {
                // Such as an address since taken by something else.
                report($e);
                $done = false;
            }

            if ($done) {
                $step->update(['undone_at' => now()]);
                $undone++;
            } else {
                $skipped++;
            }
        }

        return compact('undone', 'skipped');
    }

    /** @return array<string, mixed>|string|null what a step held, readable again */
    public static function read(AiStep $step, ?string $packed): array|string|null
    {
        if ($packed === null) {
            return null;
        }

        $plain = Crypt::decryptString($packed);

        return $step->type === 'file' ? $plain : json_decode($plain, true);
    }

    private static function undoRecord(AiStep $step, bool $regardless): bool
    {
        $class = $step->target;
        $before = self::read($step, $step->before);
        $after = self::read($step, $step->after);
        $now = $class::query()->withoutGlobalScopes()->find($step->target_key);

        if (! $regardless && ! self::same($now?->getAttributes(), $after)) {
            return false;
        }

        if ($before === null) {
            $now?->delete();

            return true;
        }

        $record = $now ?? new $class;
        $record->timestamps = false;
        $record->setRawAttributes($before + $record->getAttributes());
        $record->save();

        return true;
    }

    private static function undoFile(AiStep $step, bool $regardless): bool
    {
        $full = self::full($step->target);
        $now = is_file($full) ? file_get_contents($full) : null;

        if (! $regardless && $now !== self::read($step, $step->after)) {
            return false;
        }

        $before = self::read($step, $step->before);

        if ($before === null) {
            if ($now !== null) {
                unlink($full);
            }
        } else {
            File::ensureDirectoryExists(dirname($full));
            file_put_contents($full, $before);
        }

        return true;
    }

    /** Whether it still reads as the AI left it. When it was saved does not count. */
    private static function same(?array $now, ?array $left): bool
    {
        if ($now === null || $left === null) {
            return $now === $left;
        }

        unset($left['updated_at'], $left['created_at']);

        foreach ($left as $key => $value) {
            $held = $now[$key] ?? null;

            if (($held === null) !== ($value === null) || (string) (is_bool($held) ? (int) $held : $held) !== (string) (is_bool($value) ? (int) $value : $value)) {
                return false;
            }
        }

        return true;
    }

    private static function step(string $type, string $target, ?string $key, ?string $before, ?string $after): void
    {
        if (! self::$current) {
            throw new RuntimeException('A file changed by the AI must be changed inside AiLog::record().');
        }

        self::$current->steps()->create(['type' => $type, 'target' => $target, 'target_key' => $key, 'before' => $before, 'after' => $after]);
    }

    /** Sealed, since records and files can hold passwords and keys. */
    private static function seal(string $plain): string
    {
        return Crypt::encryptString($plain);
    }

    private static function pack(array $attributes): string
    {
        return self::seal(json_encode($attributes, JSON_THROW_ON_ERROR));
    }

    /** A path inside the site's folder, never outside it. */
    private static function full(string $path): string
    {
        if ($path === '' || str_contains($path, "\0") || preg_match('~(^|[/\\\\])\.\.([/\\\\]|$)|^([/\\\\]|[a-z]:)~i', $path)) {
            throw new RuntimeException(__('That file is outside the site.'));
        }

        return str_starts_with($path, 'custom/') ? Custom::path(substr($path, 7)) : base_path($path);
    }
}
