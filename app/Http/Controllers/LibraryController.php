<?php

namespace App\Http\Controllers;

use App\Models\LibrarySubscription;
use App\Models\Setting;
use App\Models\Video;
use App\Services\Library;
use App\Services\Stills;
use App\Services\Subscriptions;
use App\Support\Search;
use App\Support\VideoLink;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * The video library on the site: its own place, found by topic, speaker and search, with nothing
 * to enroll in or finish.
 */
class LibraryController extends Controller
{
    public function index(Request $request, Library $library, Subscriptions $subscriptions)
    {
        $search = trim((string) $request->query('search'));
        $topic = (string) $request->query('topic');
        $speaker = (string) $request->query('speaker');

        // Everyone sees what is in it, to judge whether to subscribe; only the library opens it.
        $videos = $this->shown()->with('image')
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => Search::orContains($query, 'search_text', mb_strtolower($search))))
            ->when($topic !== '', fn ($query) => $query->where('topic', $topic))
            ->when($speaker !== '', fn ($query) => $query->where('speaker', $speaker))
            // By topic, those with none last. A topic is a series, so it runs from the first lecture;
            // videos in no topic show the newest first.
            ->orderByRaw('topic is null')->orderBy('topic')->orderByRaw('case when topic is null then -id else id end')->paginate(48)->withQueryString();

        return $this->page('library.index', [
            'videos' => $videos, 'search' => $search, 'topic' => $topic, 'speaker' => $speaker,
            'topics' => $this->shown()->whereNotNull('topic')->distinct()->orderBy('topic')->pluck('topic'),
            'speakers' => $this->shown()->whereNotNull('speaker')->distinct()->orderBy('speaker')->pluck('speaker'),
        ], $request, $library, $subscriptions);
    }

    public function show(Request $request, string $slug, Library $library, Subscriptions $subscriptions)
    {
        $video = $this->shown()->where('slug', $slug)->firstOrFail();

        if (! $library->access($request->user())->open) {
            return redirect('/library');
        }

        return $this->page('library.show', ['video' => $video, 'embed' => VideoLink::embed($video->video_url)], $request, $library, $subscriptions);
    }

    /** The picture on the list, which everyone who sees the list sees. */
    public function still(string $slug, Stills $stills)
    {
        $path = $stills->path($this->shown()->where('slug', $slug)->firstOrFail());
        abort_unless($path, 404);

        return response()->file(Storage::disk('local')->path($path), ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function file(Request $request, string $slug, Library $library)
    {
        $video = $this->shown()->where('slug', $slug)->firstOrFail();
        $media = $video->video;
        abort_unless($media && $library->access($request->user())->open && Storage::disk($media->disk)->exists($media->path), 404);

        $response = response()->file(Storage::disk($media->disk)->path($media->path), [
            'Content-Type' => $media->type, 'Content-Disposition' => 'inline; filename="'.$video->slug.'.'.$media->ext.'"',
            'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff',
        ]);
        $response->setPrivate();

        return $response;
    }

    public function subscribe(Request $request, Library $library, Subscriptions $subscriptions)
    {
        $back = redirect('/library');
        $user = $request->user();

        // Signing in brings them here by a plain visit; only a press subscribes.
        if (! $request->isMethod('post')) {
            return $back;
        }

        $every = $request->validate(['every' => ['required', 'in:month,year']])['every'];

        if (! $this->offered($user, $library)) {
            return $back;
        }

        try {
            $url = Cache::lock("library-join:{$user->id}", 60)->block(10, fn () => $subscriptions->start($user, $every));
        } catch (Throwable $e) {
            report($e);

            return $back->withErrors(['library' => __('PayPal could not be reached. Nothing was charged. Please try again.')]);
        }

        return $url ? redirect()->away($url) : $back;
    }

    /** Where PayPal sends them once they have agreed. */
    public function subscribed(Request $request, Subscriptions $subscriptions)
    {
        LibrarySubscription::where('user_id', $request->user()->id)->where('status', 'pending')->latest('id')->limit(3)->get()
            ->each(fn (LibrarySubscription $one) => $subscriptions->check($one));

        return redirect('/library')->with('subscribed', true);
    }

    /** Asked first, on a page of its own. */
    public function confirm(Request $request)
    {
        $one = $this->charging($request);

        return view('confirm-action', [
            'heading' => __('Stop your subscription'),
            'lines' => array_filter([
                __('You will not be charged again.'),
                $one->paid_until?->isFuture() ? __('The library stays open until :date.', ['date' => $one->paid_until->translatedFormat('j F Y')]) : null,
            ]),
            'action' => url('/library/cancel'), 'button' => __('Stop my subscription'),
        ]);
    }

    public function cancel(Request $request, Subscriptions $subscriptions)
    {
        return $subscriptions->stop($this->charging($request))
            ? redirect('/account')->with('stopped', true)
            : redirect('/account')->withErrors(['library' => __('PayPal would not stop it just now. It will be tried again. You can also cancel it in PayPal.')]);
    }

    private function charging(Request $request): LibrarySubscription
    {
        return LibrarySubscription::where('user_id', $request->user()->id)->where('status', 'active')->latest('id')->firstOrFail();
    }

    private function shown()
    {
        return Video::query()->when(! auth()->user()?->role->editsContent(), fn ($query) => $query->where('published', true));
    }

    private function offered(?\App\Models\User $user, Library $library): bool
    {
        return ! $user || (! $library->access($user)->open && ! LibrarySubscription::where('user_id', $user->id)->where('status', 'active')->exists());
    }

    private function page(string $view, array $data, Request $request, Library $library, Subscriptions $subscriptions)
    {
        $user = $request->user();

        return response()->view($view, $data + [
            'access' => $library->access($user),
            'prices' => $this->offered($user, $library) ? $subscriptions->prices() : [],
            'firstYear' => $subscriptions->firstYear(),
            'intro' => Setting::group('library')['intro'] ?? null,
        ])->header('Cache-Control', 'private, no-store');
    }
}
