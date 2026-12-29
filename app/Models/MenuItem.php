<?php

namespace App\Models;

use App\Support\Audience;
use App\Support\Own;
use App\Support\Registration;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;

/** A link in one of the site's menus: to a page, a post, or an address. One level of submenu. */
class MenuItem extends Model
{
    public const LOCATIONS = ['header', 'buttons', 'footer'];

    /** Only addresses that go somewhere: never javascript: or the like. */
    public const ADDRESS = '~^(https?://|mailto:|tel:|#|/(?![/\\\\]))[^\s]*$~i';

    /** Who sees an announcement. A link may also be for a member level: see Audience. */
    public const AUDIENCES = ['all', 'members', 'visitors'];

    /** An address that stands for "Sign in" to visitors and "Sign out" to those signed in. */
    public const ACCOUNT = '#account';

    /** "Create account", for visitors while the site allows sign-up. */
    public const REGISTER = '#register';

    public $timestamps = false;

    protected $fillable = ['location', 'parent_id', 'label', 'page_id', 'post_id', 'url', 'new_tab', 'position', 'audience', 'style', 'color'];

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
        if ($this->url === self::ACCOUNT) {
            return auth()->check() ? __('Sign out') : __('Sign in');
        }

        if ($this->url === self::REGISTER) {
            return __('Create account');
        }

        return $this->label ? Own::t($this->label) : (string) ($this->page ?? $this->post)?->shown('title');
    }

    public function href(): string
    {
        return match (true) {
            $this->url === self::ACCOUNT => route('login'),
            $this->url === self::REGISTER => url('/register'),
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
        $audience = new Audience(auth()->user());
        // Signing out is in the account menu under their picture, so the header says it only there.
        $live = fn (self $item) => $audience->allows($item->audience)
            && ($item->url !== self::ACCOUNT || $location === 'footer' || auth()->guest())
            && ($item->url !== self::REGISTER || (auth()->guest() && Registration::allowed()))
            && ($item->page_id === null || ($item->page?->published && $audience->allows($item->page->audience)))
            && ($item->post_id === null || ($item->post?->published && $audience->allows($item->post->audience)));

        return $items->whereNull('parent_id')->filter($live)->values()->map(fn (self $top) => [
            'item' => $top,
            'children' => $items->where('parent_id', $top->id)->filter($live)->values(),
        ]);
    }
}
