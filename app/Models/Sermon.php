<?php

namespace App\Models;

use App\Support\Bible;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One sermon: recorded, filmed or written out, any or all. */
class Sermon extends Model
{
    use HasMainImage, HasTranslations, Searchable {
        words as private written;
    }

    /** The files it can have, by the column that points at each. */
    public const FILES = ['audio_id', 'video_id', 'pdf_id'];

    protected $fillable = [
        'title', 'slug', 'preached_on', 'speaker', 'passage', 'series', 'service', 'excerpt', 'body',
        'video_url', 'audio_url', 'video_id', 'audio_id', 'pdf_id', 'image_id', 'published',
    ];

    protected $casts = ['preached_on' => 'date', 'published' => 'boolean', 'book' => 'integer', 'video_id' => 'integer', 'audio_id' => 'integer', 'pdf_id' => 'integer', 'image_id' => 'integer'];

    public ?array $blocks = null;

    protected static function booted(): void
    {
        static::saving(fn (Sermon $sermon) => $sermon->book = Bible::book($sermon->passage));
    }

    /** Found by who, where in the Bible and which series too. */
    public function words(string $language): string
    {
        return trim($this->written($language).' '.self::plain(implode(' ', [$this->speaker, $this->passage, $this->series])));
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_id');
    }

    public function audio(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'audio_id');
    }

    public function pdf(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'pdf_id');
    }

    /** The title of a sermon that has this file, if one does. */
    public static function using(int $media): ?string
    {
        return self::where(function ($query) use ($media) {
            foreach (self::FILES as $column) {
                $query->orWhere($column, $media);
            }
        })->value('title');
    }
}
