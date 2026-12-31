<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Support\Audience;
use App\Services\Theme;
use App\Support\Colors;
use App\Support\Notice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/** Each menu is edited as a whole and saved in one go. */
class MenusController extends Controller
{
    public function index()
    {
        $menus = [];

        foreach (MenuItem::LOCATIONS as $location) {
            $menus[$location] = MenuItem::where('location', $location)->orderBy('position')->get()
                ->map(fn (MenuItem $item) => [
                    ...$item->only('label', 'page_id', 'post_id', 'url', 'new_tab', 'audience', 'style', 'color'),
                    'depth' => $item->parent_id ? 1 : 0,
                ])->all();
        }

        return Inertia::render('menus', [
            'menus' => $menus,
            // A link to something in the trash keeps its name here, so it can be seen for what it is.
            'pages' => Page::withTrashed()->orderBy('title')->get(['id', 'title', 'published', 'deleted_at'])->map($this->choice(...)),
            'posts' => Post::withTrashed()->latest('id')->get(['id', 'title', 'published', 'deleted_at'])->map($this->choice(...)),
            'audiences' => collect(Audience::options(visitors: true))->map(fn (string $label, string $value) => compact('value', 'label'))->values(),
            'colors' => collect(Colors::names())->map(fn ($name, $key) => ['key' => $key, 'name' => $name, 'hex' => $key === 'theme' ? Theme::color('accent') : Colors::ALL[$key]])->values(),
        ]);
    }

    /** @return array{id: int, title: string, published: bool} */
    private function choice(Page|Post $one): array
    {
        return ['id' => $one->id, 'title' => $one->trashed() ? __(':name (in the trash)', ['name' => $one->title]) : $one->title, 'published' => $one->published && ! $one->trashed()];
    }

    public function update(Request $request, string $location)
    {
        abort_unless(in_array($location, MenuItem::LOCATIONS, true), 404);

        $items = $request->validate([
            'items' => ['present', 'array', 'max:100'],
            'items.*.depth' => ['required', 'integer', 'in:0,1'],
            'items.*.label' => ['nullable', 'string', 'max:255'],
            'items.*.page_id' => ['nullable', 'integer', 'exists:pages,id'],
            'items.*.post_id' => ['nullable', 'integer', 'exists:posts,id'],
            'items.*.url' => ['nullable', 'string', 'max:500', 'regex:'.MenuItem::ADDRESS],
            'items.*.new_tab' => ['boolean'],
            'items.*.audience' => ['nullable', Rule::in(array_keys(Audience::options(visitors: true)))],
            'items.*.style' => ['nullable', 'in:solid,outline'],
            'items.*.color' => ['nullable', Rule::in(array_keys(Colors::ALL))],
        ], ['items.*.url.regex' => __('An address starts with https://, /, #, mailto: or tel:.')])['items'];

        foreach ($items as $index => $item) {
            $linked = ($item['page_id'] ?? null) || ($item['post_id'] ?? null);

            $account = in_array($item['url'] ?? null, [MenuItem::ACCOUNT, MenuItem::REGISTER], true);

            if (! $linked && ! $account && (blank($item['url'] ?? null) || blank($item['label'] ?? null))) {
                throw ValidationException::withMessages(["items.$index.label" => __('A link needs its wording and an address.')]);
            }
        }

        DB::transaction(function () use ($items, $location) {
            MenuItem::where('location', $location)->delete();
            $parent = null;

            foreach (array_values($items) as $position => $item) {
                $linked = ($item['page_id'] ?? null) || ($item['post_id'] ?? null);
                $saved = MenuItem::create([
                    'location' => $location,
                    // Buttons have no submenus.
                    'parent_id' => $item['depth'] && $location !== 'buttons' ? $parent : null,
                    'label' => $item['label'] ?? null,
                    'page_id' => $item['page_id'] ?? null,
                    'post_id' => $item['post_id'] ?? null,
                    'url' => $linked ? null : $item['url'],
                    'new_tab' => $item['new_tab'] ?? false,
                    'position' => $position,
                    'audience' => $item['audience'] ?? 'all',
                    'style' => $item['style'] ?? 'solid',
                    'color' => $item['color'] ?? 'theme',
                ]);

                if (! $item['depth']) {
                    $parent = $saved->id;
                }
            }
        });

        Notice::success(__('Saved'));

        return back();
    }
}
