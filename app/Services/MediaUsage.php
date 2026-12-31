<?php

namespace App\Services;

use App\Models\Media;
use App\Support\Search;
use Illuminate\Support\Facades\DB;

/** Where a file of the library shows: asked before it is deleted. */
class MediaUsage
{
    /** table => [what it is called, column naming it, edit address] */
    private static function places(): array
    {
        return [
            'pages' => [__('Page'), 'title', '/admin/pages/%d/edit'],
            'posts' => [__('Post'), 'title', '/admin/posts/%d/edit'],
            'products' => [__('Product'), 'title', '/admin/products/%d/edit'],
            'events' => [__('Event'), 'title', '/admin/events/%d/edit'],
            'courses' => [__('Course'), 'title', '/admin/courses/%d/edit'],
            'lessons' => [__('Lesson'), 'title', '/admin/lessons/%d/edit'],
            'programs' => [__('Program'), 'title', '/admin/programs/%d/edit'],
            'sermons' => [\App\Support\SermonSection::name(), 'title', '/admin/sermons/%d/edit'],
            'videos' => [__('Library video'), 'title', '/admin/videos/%d/edit'],
            'blogs' => [__('Blog'), 'name', '/admin/blogs/%d/edit'],
            'blog_entries' => [__('Blog entry'), 'title', null],
            'ads' => [__('Ad'), 'name', '/admin/ads'],
        ];
    }

    private const BY_NUMBER = ['image_id', 'video_id', 'audio_id', 'pdf_id', 'file_id'];

    private const BY_ADDRESS = ['body', 'blocks', 'draft', 'translations', 'pictures', 'files'];

    /** @return list<array{kind: string, name: string, url: ?string}> */
    public function of(Media $media): array
    {
        // The file's own name is in every form of its address, however the slashes were written down.
        $name = basename($media->path);
        $found = [];

        foreach (self::places() as $table => [$kind, $label, $address]) {
            $columns = DB::getSchemaBuilder()->getColumnListing($table);
            $rows = DB::table($table)
                ->where(function ($query) use ($columns, $media, $name) {
                    foreach (array_intersect(self::BY_NUMBER, $columns) as $column) {
                        $query->orWhere($column, $media->id);
                    }

                    foreach (array_intersect(self::BY_ADDRESS, $columns) as $column) {
                        Search::orContains($query, $column, $name);
                    }
                })
                ->when(in_array('deleted_at', $columns, true), fn ($query) => $query->whereNull('deleted_at'))
                ->limit(20)->get(['id', $label]);

            foreach ($rows as $row) {
                $found[] = ['kind' => $kind, 'name' => (string) $row->{$label}, 'url' => $address ? sprintf($address, $row->id) : null];
            }
        }

        // Headers, footers, logos and the like are kept with the settings.
        if (Search::orContains(DB::table('settings'), 'value', $name)->exists()) {
            $found[] = ['kind' => __('Site'), 'name' => __('A template or setting'), 'url' => '/admin/settings'];
        }

        return $found;
    }
}
