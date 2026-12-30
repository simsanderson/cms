<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One video in the library: an uploaded file or a YouTube or Vimeo link, found by topic and speaker. */
class Video extends Model
{
    use HasTranslations;

    protected $fillable = ['title', 'slug', 'body', 'speaker', 'topic', 'video_url', 'video_id', 'image_id', 'published', 'lesson_id'];

    protected $casts = ['published' => 'boolean', 'video_id' => 'integer', 'image_id' => 'integer', 'lesson_id' => 'integer'];

    protected $with = ['lesson:id,course_id,title,video_url,video_id'];

    public ?array $blocks = null;

    protected static function booted(): void
    {
        static::saving(function (Video $video) {
            $video->search_text = mb_strtolower(implode(' ', [$video->title, $video->speaker, $video->topic, strip_tags((string) $video->body)]));
        });
    }

    /** Found by who and the topic too. */
    public function words(string $language): string
    {
        $mine = $this->translations[$language] ?? [];

        return Page::plain(implode(' ', [($mine['title'] ?? null) ?: $this->title, ($mine['body'] ?? null) ?: $this->body, $this->speaker, $this->topic]));
    }

    public function video(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'video_id');
    }

    /** Where this is a lesson's video, it is kept there and nowhere else. */
    public function lesson(): BelongsTo
    {
        return $this->belongsTo(Lesson::class);
    }

    public function getVideoUrlAttribute(?string $value): ?string
    {
        return $this->lesson_id ? $this->lesson?->video_url : $value;
    }

    public function getVideoIdAttribute($value): ?int
    {
        $id = $this->lesson_id ? $this->lesson?->video_id : $value;

        return $id === null ? null : (int) $id;
    }

    /** Points each video that holds a copy of a lesson's video at that lesson. */
    public static function linkLessons(): void
    {
        $key = fn (?string $url, $file) => $file ? "file $file" : (preg_match('~(?:youtu\.be/|[?&]v=|/embed/|/live/|/shorts/|vimeo\.com/(?:video/)?)([\w-]{6,})~', (string) $url, $found) ? $found[1] : trim((string) $url));
        $lessons = [];

        // Several courses may teach with one video. The one in a program is the one looked after;
        // otherwise the first made.
        $main = Program::with('courses:id')->get()->flatMap->courses->pluck('id')->flip();
        $found = Lesson::orderByDesc('id')->get(['id', 'course_id', 'video_url', 'video_id'])->sortBy(fn (Lesson $lesson) => $main->has($lesson->course_id) ? 1 : 0);

        // The last one put down for a video wins.
        foreach ($found as $lesson) {
            if ($lesson->video_url || $lesson->video_id) {
                $lessons[$key($lesson->video_url, $lesson->video_id)] = $lesson->id;
            }
        }

        foreach (static::whereNull('lesson_id')->get() as $video) {
            if (($video->video_url || $video->video_id) && ($id = $lessons[$key($video->video_url, $video->video_id)] ?? null)) {
                static::whereKey($video->id)->update(['lesson_id' => $id, 'video_url' => null, 'video_id' => null]);
            }
        }
    }

    /** Takes the lesson's video as its own, for when the lesson is going away. */
    public function keepOwnCopy(): void
    {
        static::whereKey($this->id)->update(['video_url' => $this->video_url, 'video_id' => $this->video_id, 'lesson_id' => null]);
    }

    public function image(): BelongsTo
    {
        return $this->belongsTo(Media::class, 'image_id');
    }
}
