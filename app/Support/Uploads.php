<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Files people send with a form or at sign-up. Anyone at all can send one, so they are kept
 * away from the public folder under a name of our own, and only staff can fetch them.
 */
class Uploads
{
    public const KINDS = ['pdf', 'doc', 'docx', 'odt', 'rtf', 'txt', 'jpg', 'jpeg', 'png'];

    public const MAX_KILOBYTES = 51200;

    private const FOLDER = 'answers';

    /** The most one file may be here: ours, or less where the server takes less. */
    public static function limit(): int
    {
        $server = intdiv(ini_parse_quantity((string) ini_get('upload_max_filesize')), 1024);

        return $server > 0 ? min(self::MAX_KILOBYTES, $server) : self::MAX_KILOBYTES;
    }

    /** Puts away what has been checked and is about to be kept. @return array<int, array<string, string>> */
    public static function keep(array $answers): array
    {
        return array_map(function (array $answer) {
            $file = $answer['upload'] ?? null;
            unset($answer['upload']);

            if ($file instanceof UploadedFile) {
                $answer['file'] = $file->storeAs(self::FOLDER, Str::random(40), 'local');
            }

            return $answer;
        }, $answers);
    }

    public static function forget(?array $answers): void
    {
        foreach ($answers ?? [] as $answer) {
            if (self::path($answer)) {
                Storage::disk('local')->delete($answer['file']);
            }
        }
    }

    /** Where staff's browsers may not be told it is. */
    public static function without(?array $answers): array
    {
        return array_map(fn (array $answer) => array_diff_key($answer, ['file' => true, 'upload' => true]), $answers ?? []);
    }

    /** Sent as something to save, never something for the browser to open in place. */
    public static function download(?array $answers, string $key)
    {
        $answer = collect($answers)->firstWhere('key', $key);
        abort_unless($answer && self::path($answer) && Storage::disk('local')->exists($answer['file']), 404);

        return Storage::disk('local')->download($answer['file'], $answer['value'], ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']);
    }

    public static function name(UploadedFile $file): string
    {
        $name = trim(preg_replace('~[\x00-\x1F\x7F/\\\\%]+~u', ' ', mb_scrub($file->getClientOriginalName())) ?? '');
        $kind = strtolower($file->getClientOriginalExtension());

        return mb_strlen($name) > 120 ? mb_substr($name, 0, 100).'.'.$kind : ($name ?: 'file.'.$kind);
    }

    private static function path(array $answer): bool
    {
        return is_string($answer['file'] ?? null) && preg_match('~^'.self::FOLDER.'/[A-Za-z0-9]{40}$~', $answer['file']);
    }
}
