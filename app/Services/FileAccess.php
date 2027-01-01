<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Models\Announcement;
use App\Models\BlogEntry;
use App\Models\Event;
use App\Models\Sermon;
use App\Models\Video;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Program;
use App\Models\Revision;
use App\Models\SavedBlock;
use App\Models\DesignVersion;
use App\Models\Template;
use App\Models\Work;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Keeping a file to members means taking it out of the public folder: the web server would
 * otherwise hand it to anyone. Its address changes with it, and what links to it is rewritten.
 */
class FileAccess
{
    public function set(Media $media, string $audience): void
    {
        $disk = $audience === 'all' ? 'uploads' : 'local';

        if ($disk === $media->disk) {
            $media->update(['audience' => $audience]);

            return;
        }

        $before = [$media->url, $media->thumb_url];
        $files = array_filter([$media->path, $media->thumbPath()], fn (string $path) => Storage::disk($media->disk)->exists($path));

        foreach ($files as $path) {
            $stream = Storage::disk($media->disk)->readStream($path);

            if (! $stream || ! Storage::disk($disk)->writeStream($path, $stream)) {
                throw new RuntimeException("Could not move $path");
            }
        }

        $from = $media->disk;
        // The smaller copies are public ones, so they do not outlast a move to members.
        SmallerPictures::forget($media);

        // All or nothing, so that saving again can finish what failed. The originals go last.
        DB::transaction(function () use ($media, $audience, $disk, $before) {
            $media->update(['audience' => $audience, 'disk' => $disk]);
            $addresses = [];

            foreach (array_combine($before, [$media->url, $media->thumb_url]) as $old => $new) {
                if ($old !== '' && $new !== null) {
                    // In full first, so a full address is not left half changed.
                    $addresses += [url($old) => url($new), $old => $new];
                }
            }

            $this->relink($addresses);
        });

        if (! Storage::disk($from)->delete($files) && $disk === 'local') {
            throw new RuntimeException('The public copy could not be removed: '.implode(', ', $files));
        }
    }

    /** The title of the sermon or blog letter that shows this file to the public, if one does. */
    public static function publicUse(int $media): ?string
    {
        return Sermon::where(fn ($query) => $query->where('audio_id', $media)->orWhere('video_id', $media)->orWhere('pdf_id', $media))->value('title')
            ?? BlogEntry::where('pdf_id', $media)->value('title');
    }

    /** @param array<string, string> $addresses old => new */
    private function relink(array $addresses): void
    {
        $swap = fn (?string $text) => $text === null ? null : strtr($text, $addresses);

        foreach ([Page::class, Post::class] as $model) {
            $model::unrecorded(function () use ($model, $swap) {
            foreach ($model::query()->lazyById(100) as $record) {
                $mark = $record->wordsMark();
                $record->body = $swap($record->body);
                $record->blocks = Blocks::rewrite($record->blocks, $swap);
                $record->draft = Blocks::rewrite($record->draft, $swap);
                $translations = $record->translations;

                foreach ($translations ?? [] as $code => $one) {
                    if (isset($one['body'])) {
                        $translations[$code]['body'] = $swap($one['body']);
                    }

                    if (isset($one['blocks'])) {
                        $translations[$code]['blocks'] = array_map($swap, $one['blocks']);
                    }
                }

                // Only the address moved, so a translation that was current stays current.
                foreach ($translations ?? [] as $code => $one) {
                    if (($one['mark'] ?? null) === $mark) {
                        $translations[$code]['mark'] = $record->wordsMark();
                    }
                }

                $record->translations = $translations;
                $record->save();
            }
            });
        }

        foreach ([Product::class, Course::class, Lesson::class, Program::class, Work::class, Event::class, Sermon::class, BlogEntry::class, Video::class] as $model) {
            foreach ($model::query()->lazyById(100) as $record) {
                $record->body = $swap($record->body);
                $translations = $record->translations;

                foreach ($translations ?? [] as $code => $one) {
                    if (isset($one['body'])) {
                        $translations[$code]['body'] = $swap($one['body']);
                    }
                }

                if ($translations !== null) {
                    $record->translations = $translations;
                }

                $record->save();
            }
        }

        // Earlier versions too, so bringing one back does not bring back an old address.
        foreach (Revision::query()->lazyById(100) as $revision) {
            $data = $revision->data;
            array_walk_recursive($data, function (&$value) use ($swap) {
                $value = is_string($value) ? $swap($value) : $value;
            });
            $revision->update(['data' => $data]);
        }

        foreach (Template::all() as $template) {
            $template->update(['blocks' => Blocks::rewrite($template->blocks, $swap)]);
        }

        // Drafts and earlier designs point at the same files.
        foreach (DesignVersion::all() as $version) {
            $version->update(['data' => Blocks::rewrite($version->data, $swap)]);
        }

        foreach (SavedBlock::all() as $saved) {
            $saved->update(['blocks' => Blocks::rewrite($saved->blocks, $swap)]);
        }

        foreach ([MenuItem::class => 'url', Announcement::class => 'link_url'] as $model => $column) {
            foreach ($model::whereIn($column, array_keys($addresses))->get() as $record) {
                $record->update([$column => $addresses[$record->$column]]);
            }
        }
    }
}
