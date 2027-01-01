<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Course;
use App\Models\Event;
use App\Models\Form;
use App\Models\Media;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\User;
use App\Support\Menu;
use App\Support\Search;
use Illuminate\Http\Request;

/** Looking things up by name: the search of the whole admin, and what a link can point to. */
class FindController extends Controller
{
    /** Screens and records this person may open. */
    public function search(Request $request)
    {
        $term = trim(mb_substr((string) $request->query('q'), 0, 100));
        $user = $request->user();
        $found = [];

        foreach (Menu::for($user) as $group) {
            foreach ($group['items'] as $item) {
                if ($term === '' || mb_stripos($item['label'], $term) !== false) {
                    $found[] = ['kind' => __('Screen'), 'label' => $item['label'], 'url' => $item['url']];
                }
            }
        }

        if (mb_strlen($term) >= 2) {
            // ability => [kind, model, columns looked in, column shown, edit address]
            $kinds = [
                ['content', __('Page'), Page::class, ['title', 'slug'], 'title', '/admin/pages/%d/edit'],
                ['content', __('Post'), Post::class, ['title', 'slug'], 'title', '/admin/posts/%d/edit'],
                ['content', __('Event'), Event::class, ['title'], 'title', '/admin/events/%d/edit'],
                ['store', __('Product'), Product::class, ['title', 'sku'], 'title', '/admin/products/%d/edit'],
                ['courses', __('Course'), Course::class, ['title'], 'title', '/admin/courses/%d/edit'],
                ['forms', __('Form'), Form::class, ['name'], 'name', '/admin/forms/%d/edit'],
                ['users', __('Person'), User::class, ['name', 'email'], 'name', '/admin/users?search=%s'],
            ];

            foreach ($kinds as [$ability, $kind, $model, $columns, $shown, $address]) {
                if (! $user->can($ability)) {
                    continue;
                }

                $rows = $model::query()->where(function ($query) use ($columns, $term) {
                    foreach ($columns as $column) {
                        Search::orContains($query, $column, $term);
                    }
                })->latest('id')->limit(5)->get();

                foreach ($rows as $row) {
                    $url = $model === User::class ? sprintf($address, rawurlencode($row->email)) : sprintf($address, $row->id);
                    $found[] = ['kind' => $kind, 'label' => (string) $row->{$shown}, 'url' => $url];
                }
            }
        }

        return response()->json(['found' => $found]);
    }

    /** Where a link on the site can go. Drafts and files are offered to editors only. */
    public function links(Request $request)
    {
        $term = trim(mb_substr((string) $request->query('q'), 0, 100));
        $editor = $request->user()->role->editsContent();
        $found = [];
        $match = fn ($query) => $query->when($term !== '', fn ($query) => $query->where(fn ($query) => Search::orContains($query, 'title', $term)));

        foreach ([[__('Page'), Page::class, ''], [__('Post'), Post::class, '/blog'], [__('Event'), Event::class, '/events']] as [$kind, $model, $prefix]) {
            foreach ($match($model::query())->when(! $editor, fn ($query) => $query->where('published', true))->latest('id')->limit(6)->get() as $row) {
                $url = $row instanceof Page && $row->is_home ? '/' : "$prefix/{$row->slug}";
                $found[] = ['kind' => $row->published ? $kind : __(':kind, draft', ['kind' => $kind]), 'label' => $row->title, 'url' => $url];
            }
        }

        if ($editor && $term !== '') {
            foreach ($match(Media::query()->where('disk', '!=', 'local'))->latest('id')->limit(6)->get() as $file) {
                $found[] = ['kind' => __('File'), 'label' => (string) $file->title, 'url' => $file->url];
            }
        }

        return response()->json(['found' => $found]);
    }
}
