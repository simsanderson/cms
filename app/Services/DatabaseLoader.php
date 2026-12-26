<?php

namespace App\Services;

use App\Models\Translation;
use Illuminate\Contracts\Translation\Loader;
use Illuminate\Support\Arr;
use Throwable;

/** The language files, with this site's own wording from the database laid over them. */
class DatabaseLoader implements Loader
{
    /** @var array<string, array<string, string>> */
    private array $rows = [];

    public function __construct(private Loader $files) {}

    public function files(): Loader
    {
        return $this->files;
    }

    public function load($locale, $group, $namespace = null)
    {
        $lines = $this->files->load($locale, $group, $namespace);

        if ($group === '*' && $namespace === '*') {
            // JSON strings have no English fallback of their own, so reworded English goes underneath.
            $own = fn (array $rows) => array_filter($rows, fn ($key) => ! str_contains($key, '::'), ARRAY_FILTER_USE_KEY);
            $english = $locale === 'en' ? [] : $own($this->rows('en'));

            return array_merge($english, $lines, $own($this->rows($locale)));
        }

        $prefix = ($namespace && $namespace !== '*' ? "$namespace::" : '')."$group.";

        foreach ($this->rows($locale) as $key => $value) {
            if (str_starts_with($key, $prefix)) {
                Arr::set($lines, substr($key, strlen($prefix)), $value);
            }
        }

        return $lines;
    }

    public function forget(): void
    {
        $this->rows = [];
    }

    /** @return array<string, string> */
    private function rows(string $locale): array
    {
        try {
            return $this->rows[$locale] ??= Translation::where('locale', $locale)->pluck('value', 'key')->all();
        } catch (Throwable) {
            return []; // not set up yet
        }
    }

    public function addNamespace($namespace, $hint)
    {
        $this->files->addNamespace($namespace, $hint);
    }

    public function addJsonPath($path)
    {
        $this->files->addJsonPath($path);
    }

    public function namespaces()
    {
        return $this->files->namespaces();
    }

    public function __call(string $method, array $arguments)
    {
        return $this->files->{$method}(...$arguments);
    }
}
