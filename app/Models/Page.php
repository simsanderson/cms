<?php

namespace App\Models;

use App\Support\SermonSection;
use Illuminate\Database\Eloquent\Model;

class Page extends Model
{
    /** Addresses the system itself uses, so no page may take them. */
    public const RESERVED = ['book', 'member-directory', 'admin', 'api', 'setup', 'up', 'livewire', 'storage', 'vendor', 'css', 'js', 'fonts', 'language', 'account', 'menus', 'offline', 'register', 'app-manifest', 'admin-manifest', 'push-subscription', 'blog', 'blogs', 'form', 'invite', 'uploads', 'private', 'build', 'app-icons', 'search', 'shop', 'cart', 'checkout', 'order', 'courses', 'programs', 'my-work', 'library', 'events', 'membership', 'certificate', 'feed', 'ad', 'newsletter', 'custom', 'academy'];

    /** @return list<string> those, and whatever the sermon section has been named. */
    public static function reserved(): array
    {
        return [...self::RESERVED, 'sermons', SermonSection::path()];
    }

    use HasHistory, HasMainImage, HasTranslations, Searchable, Trashable;

    protected $fillable = ['audience', 'image_id', 'title', 'slug', 'body', 'blocks', 'design', 'published', 'is_home', 'publish_at', 'search_title', 'search_description'];

    protected $casts = ['blocks' => 'array', 'design' => 'array', 'design_draft' => 'array', 'published' => 'boolean', 'is_home' => 'boolean', 'publish_at' => 'datetime'];

    protected static function booted(): void
    {
        // There is one home page: choosing another takes the job from the old one.
        // The home page chosen while this one was in the trash keeps the job.
        static::restoring(function (Page $page) {
            if ($page->is_home && static::where('is_home', true)->exists()) {
                $page->is_home = false;
            }
        });

        // A time already past means now; once it is out there is nothing left to wait for.
        static::saving(function (Page $page) {
            if ($page->publish_at && $page->publish_at->isPast()) {
                $page->published = true;
            }

            if ($page->published) {
                $page->publish_at = null;
            }
        });

        static::saved(function (Page $page) {
            if ($page->is_home) {
                static::whereKeyNot($page->getKey())->where('is_home', true)->update(['is_home' => false]);
            }
        });
    }
}
