<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** A link in one of the site's menus: to a page, a post, or an address. One level of submenu. */
class MenuItem extends Model
{
    public const LOCATIONS = ['header', 'footer'];

    public $timestamps = false;

    protected $fillable = ['location', 'parent_id', 'label', 'page_id', 'post_id', 'url', 'new_tab', 'position'];

    protected $casts = ['new_tab' => 'boolean'];

    public function page(): BelongsTo
    {
        return $this->belongsTo(Page::class);
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** The wording given, or else the title of what is linked. */
    public function text(): string
    {
        return $this->label ?: (string) ($this->page?->title ?? $this->post?->title);
    }

    public function href(): string
    {
        return match (true) {
            $this->page !== null => url($this->page->is_home ? '/' : '/'.$this->page->slug),
            $this->post !== null => url('/blog/'.$this->post->slug),
            default => str_starts_with((string) $this->url, '/') ? url($this->url) : (string) $this->url,
        };
    }

    /**
     * What visitors see in one place: drafts are left out, with whatever sits under them.
     *
     * @return Collection<int, array{item: self, children: Collection<int, self>}>
     */
    public static function tree(string $location): Collection
    {
        $items = static::where('location', $location)->with(['page', 'post'])->orderBy('position')->get();
        $live = fn (self $item) => ($item->page_id === null || $item->page?->published)
            && ($item->post_id === null || $item->post?->published);

        return $items->whereNull('parent_id')->filter($live)->values()->map(fn (self $top) => [
            'item' => $top,
            'children' => $items->where('parent_id', $top->id)->filter($live)->values(),
        ]);
    }
}
