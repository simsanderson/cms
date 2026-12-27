<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Page;

class PageController extends Controller
{
    use ReadsContent;

    public function home()
    {
        $page = Page::where('is_home', true)->first();

        if ($page && $this->mayRead($page)) {
            return view('page', ['page' => $page]);
        }

        if ($page?->published) {
            return $this->refuse($page);
        }

        // Staff go to the admin to make one; anyone else would meet a locked door there.
        return auth()->user()?->can('staff') ? redirect('/admin') : view('welcome-empty');
    }

    public function show(string $slug)
    {
        $page = Page::where('slug', $slug)->firstOrFail();

        return $this->mayRead($page) ? view('page', ['page' => $page]) : $this->refuse($page);
    }
}
