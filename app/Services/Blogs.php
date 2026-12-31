<?php

namespace App\Services;

use App\Mail\SiteNotice;
use App\Models\BlogEntry;
use App\Models\BlogFollower;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Telling followers of what is new, and asking a visitor whether they did ask to follow. */
class Blogs
{
    public function __construct(private Notifier $notifier) {}

    public function ask(BlogFollower $follower): void
    {
        $blog = $follower->blog;

        try {
            Languages::in($follower->language, fn () => Mail::to($follower->email)->send(new SiteNotice(
                __('Follow :name?', ['name' => $blog->name]),
                __('Someone, we hope you, asked for new writing from :name to be sent to this address. If it was not you, do nothing and nothing will be sent.', ['name' => $blog->name]),
                url('/blogs/follow/'.$follower->token),
            )));
        } catch (Throwable $e) {
            report($e);
        }
    }

    /** A few at a time as visits come in, so no scheduled task is needed and no host is flooded. */
    public function send(int $most = 50): void
    {
        BlogFollower::whereNull('confirmed_at')->where('updated_at', '<', now()->subWeek())->delete();

        $due = BlogEntry::with('blog')->where('published', true)->where('notify', true)->whereNull('notified_at')
            ->whereHas('blog', fn ($query) => $query->where('published', true))->oldest('published_at')->limit(5)->get();

        foreach ($due as $entry) {
            if ($most <= 0) {
                return;
            }

            $next = BlogFollower::with('user')->where('blog_id', $entry->blog_id)->where('id', '>', $entry->sent_to)
                ->where('confirmed_at', '<=', $entry->published_at)->orderBy('id')->limit($most)->get();

            if ($next->isEmpty()) {
                BlogEntry::whereKey($entry->id)->update(['notified_at' => now()]);

                continue;
            }

            // Claimed first, so two visits at once do not write twice.
            if (! BlogEntry::whereKey($entry->id)->where('sent_to', $entry->sent_to)->update(['sent_to' => $next->last()->id])) {
                continue;
            }

            $most -= $next->count();
            $next->each(fn (BlogFollower $follower) => $this->tell($follower, $entry));
        }
    }

    private function tell(BlogFollower $follower, BlogEntry $entry): void
    {
        $title = fn () => __(':name: :title', ['name' => $entry->blog->name, 'title' => $entry->shown('title')]);
        $body = fn () => (string) ($entry->shown('excerpt') ?: Str::limit(BlogEntry::plain((string) $entry->shown('body')), 200));

        if ($follower->user && mb_strtolower($follower->user->email) === $follower->email) {
            $this->notifier->send([$follower->user], $title, $body, url($entry->path()), stop: url('/blogs/follow/'.$follower->token));

            return;
        }

        try {
            Languages::in($follower->language, fn () => Mail::to($follower->email)->send(new SiteNotice($title(), $body(), url($entry->path()), url('/blogs/follow/'.$follower->token))));
        } catch (Throwable $e) {
            report($e);
        }
    }
}
