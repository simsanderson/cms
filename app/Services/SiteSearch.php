<?php

namespace App\Services;

use App\Models\BlogEntry;
use App\Models\Course;
use App\Models\Event;
use App\Models\Page;
use App\Models\Post;
use App\Models\Program;
use App\Models\Sermon;
use App\Models\Video;
use App\Models\Product;
use App\Models\User;
use App\Support\Audience;
use App\Support\SermonSection;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/** Finds published pages and posts, and only ones the person asking may read. */
class SiteSearch
{
    private const MOST = 200;

    /** @return Collection<int, array{title: string, url: string, excerpt: string, date: mixed, rank: int, order: int}> */
    public function find(string $query, ?User $user): Collection
    {
        $words = array_slice(array_unique(array_filter(explode(' ', Page::fold(Str::squish($query))))), 0, 8);

        if ($words === []) {
            return collect();
        }

        $audience = new Audience($user);
        $allowed = array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)));
        $found = collect();

        $library = app(Library::class)->access($user)->open;

        foreach ([Page::class, Post::class, Product::class, Course::class, Program::class, Event::class, Sermon::class, BlogEntry::class, Video::class] as $model) {
            // A search result is a link, and those are for who has the library.
            if ($model === Video::class && ! $library) {
                continue;
            }

            $records = $model::where('published', true)
                ->when($model === Post::class, fn ($query) => $query->out())
                // Sermons are open to all and have no such column.
                ->when($model === Product::class, fn ($query) => $query->seenBy($user))
                ->when($model !== Product::class && ! $user?->role->editsContent() && ! in_array($model, [Sermon::class, BlogEntry::class, Video::class], true), fn ($query) => $query->whereIn('audience', $allowed))
                ->when($model === BlogEntry::class, fn ($query) => $query->with('blog')->whereHas('blog', fn ($query) => $query->where('published', true)))
                ->where(function ($query) use ($words) {
                    foreach ($words as $word) {
                        $query->where('search_text', 'like', '%'.addcslashes($word, '%_\\').'%');
                    }
                })
                ->latest('updated_at')->limit(self::MOST)->get();

            foreach ($records as $record) {
                // Again in the reader's own language: the column holds them all.
                $text = $record->words(app()->getLocale());
                $folded = Page::fold($text);

                if (! collect($words)->every(fn (string $word) => str_contains($folded, $word))) {
                    continue;
                }

                $title = (string) $record->shown('title');
                $rest = trim(Str::after($text, Page::plain($title)));
                $found->push([
                    'title' => $title,
                    'url' => match (true) {
                        $record instanceof Page => url($record->is_home ? '/' : $record->slug),
                        $record instanceof Product => url('shop/'.$record->slug),
                        $record instanceof Course => url('courses/'.$record->slug),
                        $record instanceof Program => url('programs/'.$record->slug),
                        $record instanceof Event => url('events/'.$record->slug),
                        $record instanceof Video => url('library/'.$record->slug),
                        $record instanceof BlogEntry => url($record->path()),
                        $record instanceof Sermon => SermonSection::url('/'.$record->slug),
                        default => url('blog/'.$record->slug),
                    },
                    'excerpt' => Str::excerpt($rest, $words[0], ['radius' => 90]) ?? Str::limit($rest, 180),
                    'date' => $record instanceof Post ? $record->published_at : null,
                    // A word in the title counts for more than one further down.
                    'rank' => count(array_filter($words, fn (string $word) => str_contains(Page::fold($title), $word))),
                    'order' => $record->updated_at?->getTimestamp() ?? 0,
                ]);
            }
        }

        return $found->sortBy([['rank', 'desc'], ['order', 'desc']])->values();
    }
}
