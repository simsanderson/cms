<?php

namespace App\Http\Controllers;

use App\Models\Page;

class PageController extends Controller
{
    public function home()
    {
        $page = Page::where('is_home', true)->first();

        return $page && $this->mayRead($page) ? view('page', ['page' => $page]) : redirect('/admin');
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
