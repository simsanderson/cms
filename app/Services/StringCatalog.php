<?php

namespace App\Services;

use App\Models\Translation;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Every string the site can show: our own (found by reading the code for __()), the ones the
 * admin software and framework ship, and any added by hand.
 */
class StringCatalog
{
    /** @return array<string, array{english: string, source: string}> keyed by translation key */
    public function all(): array
    {
        $strings = [];

        foreach ([app_path(), resource_path('views')] as $folder) {
            foreach (File::allFiles($folder) as $file) {
                preg_match_all('/(?<![\w>])__\(\s*(\'(?:\\\\.|[^\'\\\\])*\'|"(?:\\\\.|[^"\\\\$])*")/s', $file->getContents(), $found);

                foreach ($found[1] as $literal) {
                    $text = stripcslashes(substr($literal, 1, -1));

                    if (! str_contains($text, '::')) {
                        $strings[$text] = ['english' => $text, 'source' => 'site'];
                    }
                }
            }
        }

        foreach ($this->shipped() as $prefix => $folder) {
            foreach (File::isDirectory("$folder/en") ? File::allFiles("$folder/en") : [] as $file) {
                $group = str_replace('\\', '/', substr($file->getRelativePathname(), 0, -4));

                foreach (Arr::dot(require $file->getPathname()) as $item => $text) {
                    if (is_string($text) && $text !== '' && ! str_starts_with($item, 'custom.')) {
                        $strings["$prefix$group.$item"] = ['english' => $text, 'source' => 'software'];
                    }
                }
            }
        }

        foreach (Translation::where('locale', 'en')->pluck('value', 'key') as $key => $value) {
            $strings[$key] = ['english' => $value, 'source' => $strings[$key]['source'] ?? 'added'];
        }

        return $strings;
    }

    /**
     * Each string with its wording in one language, and whether that wording is missing,
     * or was made from older English.
     *
     * @return array<string, array{english: string, source: string, value: ?string, status: string}>
     */
    public function in(string $locale): array
    {
        $rows = Translation::where('locale', $locale)->get()->keyBy('key');
        $files = app('translation.loader')->files();
        $groups = [];
        $strings = $this->all();

        foreach ($strings as $key => &$string) {
            $row = $rows->get($key);
            $value = $row?->value;

            if ($value === null) {
                [$namespace, $group, $item] = $this->parse($key);
                $lines = $groups["$namespace|$group"] ??= $files->load($locale, $group, $namespace);
                $value = $group === '*' ? ($lines[$key] ?? null) : Arr::get($lines, $item);
            }

            $string['value'] = is_string($value) ? $value : null;
            $string['status'] = match (true) {
                $locale === 'en' => 'done',
                $string['value'] === null => 'missing',
                $row?->source_hash !== null && $row->source_hash !== sha1($string['english']) => 'outdated',
                default => 'done',
            };
        }

        return $strings;
    }

    /** @return array{0: string, 1: string, 2: ?string} namespace, group, item */
    private function parse(string $key): array
    {
        if (preg_match('/^([\w-]+)::([\w\/-]+)\.(.+)$/', $key, $m)) {
            return [$m[1], $m[2], $m[3]];
        }

        if (preg_match('/^(auth|pagination|passwords|validation)\.(\S+)$/', $key, $m)) {
            return ['*', $m[1], $m[2]];
        }

        return ['*', '*', null];
    }

    /** @return array<string, string> key prefix => language folder */
    private function shipped(): array
    {
        $folders = ['' => base_path('vendor/laravel/framework/src/Illuminate/Translation/lang')];

        app('translator'); // packages register their language folders when it is first used

        foreach (app('translation.loader')->namespaces() as $namespace => $folder) {
            if (str_starts_with($namespace, 'filament')) {
                $folders["$namespace::"] = $folder;
            }
        }

        return $folders;
    }
}
