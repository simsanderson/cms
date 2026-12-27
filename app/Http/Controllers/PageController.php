<?php

namespace App\Http\Controllers;

use App\Models\Page;

class PageController extends Controller
{
    public function home()
    {
        $page = Page::where('is_home', true)->first();

        if ($page && $this->mayRead($page)) {
            return view('page', ['page' => $page]);
        }

        // Staff go to the admin to make one; anyone else would meet a locked door there.
        return auth()->user()?->can('staff') ? redirect('/admin') : view('welcome-empty');
    }

    public function show(string $slug)
    {
        $page = Page::where('slug', $slug)->firstOrFail();

        abort_unless($this->mayRead($page), 404);

        return view('page', ['page' => $page]);
    }

    /** Drafts are visible only to people who can edit them, as a preview. */
    private function mayRead(Page $page): bool
    {
        return $page->published || (bool) auth()->user()?->role->editsContent();
    }
}
