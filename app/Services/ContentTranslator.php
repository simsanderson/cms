<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

/**
 * Pages, posts, products, courses and the rest, put into the site's other languages in one go.
 * Only what has no words yet in a language is filled; what a person wrote there is left alone.
 */
class ContentTranslator
{
    private const KINDS = [Models\Page::class, Models\Post::class, Models\Product::class, Models\Program::class, Models\Course::class, Models\Lesson::class, Models\Event::class, Models\Sermon::class, Models\Video::class, Models\BlogEntry::class];

    public function __construct(private MachineTranslator $translator) {}

    /**
     * @return array{0: int, 1: int} how many pieces were translated, and how many still wait
     */
    public function missing(int $budget): array
    {
        $saved = $left = 0;

        foreach (array_keys(Languages::others()) as $code) {
            foreach (self::KINDS as $kind) {
                $model = new $kind;
                $published = Schema::hasColumn($model->getTable(), 'published');

                foreach ($kind::query()->when($published, fn ($query) => $query->where('published', true))->lazyById(100) as $record) {
                    $words = $this->waiting($record, $code);

                    if ($words === []) {
                        continue;
                    }

                    // A whole page at a time, so its parts are worded alike.
                    if ($budget <= 0) {
                        $left += count($words);

                        continue;
                    }

                    $budget -= count($words);
                    $done = [];

                    foreach ($this->batches($words) as $batch) {
                        $done += $this->translator->several($batch, $code);
                    }

                    $this->keep($record, $code, $done);
                    $saved += count($done);
                    $left += count($words) - count($done);
                }
            }
        }

        return [$saved, $left];
    }

    /** @return array<string, string> the English with nothing yet in that language; blocks under @place */
    private function waiting(Model $record, string $code): array
    {
        $have = $record->translations[$code] ?? [];
        $words = [];

        foreach ($record::TRANSLATED as $field) {
            $english = $record->getAttribute($field);

            if (is_string($english) && filled($english) && blank($have[$field] ?? null)) {
                $words[$field] = $english;
            }
        }

        foreach (Blocks::words($record->blocks ?? null) as $place => $english) {
            if (blank($have['blocks'][$place] ?? null)) {
                $words['@'.$place] = $english;
            }
        }

        return $words;
    }

    /** Small enough that the answer is not cut off. @return list<array<string, string>> */
    private function batches(array $words): array
    {
        $batches = [];
        $now = [];
        $size = 0;

        foreach ($words as $key => $text) {
            if ($now !== [] && (count($now) >= MachineTranslator::PER_REQUEST || $size + mb_strlen($text) > 8000)) {
                $batches[] = $now;
                $now = [];
                $size = 0;
            }

            $now[$key] = $text;
            $size += mb_strlen($text);
        }

        return $now === [] ? $batches : [...$batches, $now];
    }

    private function keep(Model $record, string $code, array $done): void
    {
        if ($done === []) {
            return;
        }

        $all = $record->translations ?? [];
        $had = isset($all[$code]);
        $one = $all[$code] ?? [];

        foreach ($done as $key => $text) {
            str_starts_with((string) $key, '@') ? $one['blocks'][substr($key, 1)] = $text : $one[$key] = $text;
        }

        // What was there before may be behind the English; only wholly new wording is marked current.
        if (! $had) {
            $one['mark'] = $record->wordsMark();
        }

        $all[$code] = $one;
        $record->translations = $all;
        $record->save();
    }
}
