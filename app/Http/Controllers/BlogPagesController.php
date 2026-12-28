<?php

namespace App\Http\Controllers;

use App\Models\Blog;
use App\Models\BlogFollower;
use App\Services\Blogs;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/** The writers' pages on the site, and following them. */
class BlogPagesController extends Controller
{
    public function index()
    {
        return view('writers.index', ['blogs' => Blog::with('image')->where('published', true)->withMax(['entries as latest' => fn ($query) => $query->where('published', true)], 'written_on')->orderBy('name')->get()]);
    }

    public function show(Request $request, string $slug)
    {
        $blog = $this->blog($request, $slug);
        $entries = $blog->entries()->with('image')->when(! $blog->writtenBy($request->user()), fn ($query) => $query->where('published', true))
            ->latest('written_on')->latest('id')->paginate(10);

        return response()->view('writers.show', ['blog' => $blog, 'entries' => $entries, 'following' => $this->mine($request, $blog)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function entry(Request $request, string $slug, string $entry)
    {
        $blog = $this->blog($request, $slug);
        $found = $blog->entries()->with(['image', 'pdf'])->where('slug', $entry)
            ->when(! $blog->writtenBy($request->user()), fn ($query) => $query->where('published', true))->firstOrFail();

        return response()->view('writers.entry', ['blog' => $blog, 'entry' => $found, 'following' => $this->mine($request, $blog)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function follow(Request $request, string $slug, Blogs $blogs)
    {
        $blog = Blog::where('slug', $slug)->where('published', true)->firstOrFail();
        $back = redirect('/blogs/'.$blog->slug)->withFragment('follow');
        $user = $request->user();

        // A box people do not see; only a program fills it in. It is told all went well.
        if ($request->filled('hp_web')) {
            return $back->with('asked', true);
        }

        $email = mb_strtolower($user?->email ?? $request->validate(['email' => ['required', 'email', 'max:255']])['email']);
        $follower = $blog->followers()->firstOrNew(['email' => $email], ['token' => Str::random(40)]);

        if ($user) {
            $follower->fill(['user_id' => $user->id, 'language' => app()->getLocale()]);
            $follower->confirmed_at ??= now();
            $follower->save();

            return $back;
        }

        // Said the same whoever it is, and never asked over and over of one address.
        if (! $follower->confirmed_at && (! $follower->exists || $follower->updated_at->lessThan(now()->subHour()))) {
            $follower->fill(['language' => app()->getLocale()]);
            $follower->updated_at = now();
            $follower->save();
            $blogs->ask($follower);
        }

        return $back->with('asked', true);
    }

    public function unfollow(Request $request, string $slug)
    {
        $blog = Blog::where('slug', $slug)->firstOrFail();
        $this->mine($request, $blog)?->delete();

        return redirect('/blogs/'.$blog->slug)->withFragment('follow');
    }

    /** Asked first, on a page of its own: a mail reader opening links must change nothing. */
    public function link(string $token)
    {
        $follower = BlogFollower::with('blog')->where('token', $token)->firstOrFail();
        $new = ! $follower->confirmed_at;

        return response()->view('confirm-action', [
            'heading' => $new ? __('Follow :name?', ['name' => $follower->blog->name]) : __('Stop following :name?', ['name' => $follower->blog->name]),
            'lines' => [$follower->email],
            'action' => url('/blogs/follow/'.$token.($new ? '' : '/stop')), 'button' => $new ? __('Yes, send me new writing') : __('Stop following'),
        ])->header('Referrer-Policy', 'no-referrer');
    }

    public function confirm(string $token)
    {
        $follower = BlogFollower::with('blog')->where('token', $token)->firstOrFail();
        $follower->confirmed_at ??= now();
        $follower->save();

        return redirect('/blogs/'.$follower->blog->slug)->with('followed', true);
    }

    public function stop(string $token)
    {
        $follower = BlogFollower::with('blog')->where('token', $token)->firstOrFail();
        $follower->delete();

        return redirect('/blogs/'.$follower->blog->slug)->with('left', true);
    }

    private function blog(Request $request, string $slug): Blog
    {
        $blog = Blog::with('image')->where('slug', $slug)->firstOrFail();
        abort_unless($blog->published || $blog->writtenBy($request->user()), 404);

        return $blog;
    }

    private function mine(Request $request, Blog $blog): ?BlogFollower
    {
        $user = $request->user();

        return $user ? $blog->followers()->where(fn ($query) => $query->where('user_id', $user->id)->orWhere('email', mb_strtolower($user->email)))->whereNotNull('confirmed_at')->first() : null;
    }
}
