<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models;
use App\Services\Changes;
use App\Support\Notice;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Every kept version of one thing, what each save changed, and going back to one. Which kind it
 * is comes from the route, so each sits behind the same permission as the thing itself.
 */
class HistoryController extends Controller
{
    public const KINDS = [
        'pages' => Models\Page::class, 'posts' => Models\Post::class, 'courses' => Models\Course::class,
        'lessons' => Models\Lesson::class, 'products' => Models\Product::class, 'events' => Models\Event::class,
    ];

    public function index(Request $request, int $id)
    {
        [$record, $path] = $this->record($request, $id);
        $versions = $record->revisions()->with('user:id,name')->latest('id')->get();

        return Inertia::render('history', [
            'title' => $record->title,
            'back' => "/admin/$path/{$record->id}/edit",
            'restore' => "/admin/$path/{$record->id}/history",
            // Pages and posts can also be looked at as they were.
            'view' => in_array($path, ['pages', 'posts'], true) ? "/admin/$path/{$record->id}/history" : null,
            'versions' => $versions->values()->map(fn (Models\Revision $one, int $at) => [
                'id' => $one->id,
                'when' => $one->created_at->translatedFormat('j M Y, H:i'),
                'who' => $one->user?->name,
                'first' => ! isset($versions[$at + 1]),
                'changes' => isset($versions[$at + 1]) ? Changes::between($versions[$at + 1]->data, $one->data) : [],
            ])->all(),
        ]);
    }

    public function restore(Request $request, int $id, int $revision)
    {
        [$record] = $this->record($request, $id);
        $record->fill($record->revisions()->findOrFail($revision)->data)->save();
        Notice::success(__('Brought back'));

        return back();
    }

    /** @return array{0: Model, 1: string} */
    private function record(Request $request, int $id): array
    {
        $path = explode('/', $request->path())[1];
        $class = self::KINDS[$path] ?? abort(404);

        return [$class::findOrFail($id), $path];
    }
}
