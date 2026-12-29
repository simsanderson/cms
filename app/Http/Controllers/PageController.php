<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Page;
use App\Support\SermonSection;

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
        // In the Appearance preview's frame, the look is what they want to see.
        return auth()->user()?->can('staff') && request()->headers->get('sec-fetch-dest') !== 'iframe' ? redirect('/admin') : view('welcome-empty');
    }

    public function show(string $slug)
    {
        if ($slug === SermonSection::path()) {
            return app()->call([app(SermonController::class), 'index']);
        }

        $page = Page::where('slug', $slug)->firstOrFail();

        return $this->mayRead($page) ? view('page', ['page' => $page]) : $this->refuse($page);
    }
}
