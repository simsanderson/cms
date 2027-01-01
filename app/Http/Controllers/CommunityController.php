<?php

namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Services\MyData;
use App\Services\Notifier;
use App\Support\Community;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Comments, the member directory, and a person's own hold on what is kept about them. */
class CommunityController extends Controller
{
    public function comment(Request $request, string $slug, Notifier $notifier)
    {
        abort_unless(Community::comments(), 404);
        $post = Post::for($request->user())->where('slug', $slug)->firstOrFail();
        $user = $request->user();
        abort_unless($user || Community::guests(), 403);
        $back = redirect('/blog/'.$post->slug)->with('commented', true)->withFragment('comments');

        // A box people do not see; only a program fills it in. It is told all went well.
        if ($request->filled('hp_web')) {
            return $back;
        }

        $data = $request->validate([
            'name' => [$user ? 'nullable' : 'required', 'string', 'max:100'],
            'email' => [$user ? 'nullable' : 'required', 'email', 'max:255'],
            'body' => ['required', 'string', 'max:3000'],
        ], [], ['name' => __('Name'), 'email' => __('Email'), 'body' => __('Comment')]);

        // Told when there is something new to look at, not once for each that follows.
        $tell = ! Comment::where('approved', false)->exists();
        Comment::create(['post_id' => $post->id, 'user_id' => $user?->id, 'name' => $user?->name ?? $data['name'], 'email' => $user?->email ?? $data['email'], 'body' => $data['body']]);

        if ($tell) {
            $notifier->send(User::where('role', '!=', 'member')->get()->filter(fn (User $staff) => Gate::forUser($staff)->allows('content')),
                fn () => __('Comments are waiting'), fn () => $post->title, url('/admin/comments'));
        }

        return $back;
    }

    public function directory()
    {
        abort_unless(Community::directory(), 404);

        return response()->view('directory', ['people' => User::where('listed', true)->whereNull('pending')->orderBy('name')->paginate(48)])
            ->header('Cache-Control', 'private, no-store');
    }

    public function listing(Request $request)
    {
        abort_unless(Community::directory(), 404);
        $data = $request->validate(['listed' => ['nullable', 'boolean'], 'listed_email' => ['nullable', 'boolean'], 'about' => ['nullable', 'string', 'max:500']]);
        $request->user()->forceFill(['listed' => (bool) ($data['listed'] ?? false), 'listed_email' => (bool) ($data['listed_email'] ?? false), 'about' => $data['about'] ?? null])->save();

        return redirect('/account')->with('listing_saved', true)->withFragment('directory');
    }

    public function download(Request $request, MyData $data)
    {
        $json = json_encode($data->of($request->user()), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);

        return response()->streamDownload(fn () => print ($json), 'my-data.json', ['Content-Type' => 'application/json', 'Cache-Control' => 'private, no-store']);
    }

    /** Asked first, on a page of its own. */
    public function removal()
    {
        return response()->view('confirm-action', [
            'heading' => __('Ask for my account to be removed'),
            'lines' => [__('Staff are told, and remove your account. Records the site must keep, such as of payments, stay.')],
            'action' => url('/account/removal'), 'button' => __('Ask for removal'),
        ]);
    }

    public function askRemoval(Request $request, Notifier $notifier)
    {
        $user = $request->user();

        if (! $user->removal_asked_at) {
            $user->forceFill(['removal_asked_at' => now(), 'listed' => false])->save();
            $notifier->send(User::all()->filter(fn (User $staff) => Gate::forUser($staff)->allows('users') && $staff->isNot($user)),
                fn () => __('Someone asked for their account to be removed'), fn () => $user->name.' <'.$user->email.'>', url('/admin/users?search='.urlencode($user->email)));
        }

        return redirect('/account')->with('removal_asked', true)->withFragment('my-data');
    }
}
