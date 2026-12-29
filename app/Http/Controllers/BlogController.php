<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Byline;
use App\Models\Post;
use App\Models\Section;

class BlogController extends Controller
{
    use ReadsContent;

    public function index()
    {
        return view('blog.index', ['posts' => $this->listed()->simplePaginate(10)]);
    }

    public function section(string $slug)
    {
        $section = Section::where('slug', $slug)->firstOrFail();

        return view('blog.section', ['section' => $section, 'posts' => $this->listed()->where('section_id', $section->id)->simplePaginate(10)]);
    }

    public function byline(string $slug)
    {
        $byline = Byline::where('slug', $slug)->firstOrFail();

        return view('blog.byline', ['byline' => $byline, 'posts' => $this->listed()->where('byline_id', $byline->id)->simplePaginate(10)]);
    }

    /** The newest posts anyone may read, for feed readers. */
    public function feed(?string $slug = null)
    {
        $section = $slug === null ? null : Section::where('slug', $slug)->firstOrFail();
        $posts = Post::out()->where('audience', 'all')->when($section, fn ($query) => $query->where('section_id', $section->id))
            ->with(['byline', 'section'])->latest('published_at')->latest('id')->limit(30)->get();

        return response()->view('blog.feed', ['posts' => $posts, 'section' => $section])->header('Content-Type', 'application/rss+xml; charset=utf-8');
    }

    private function listed()
    {
        return Post::for(auth()->user())->with(['section', 'byline', 'image'])->latest('published_at')->latest('id');
    }

    public function show(string $slug)
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        return $this->mayRead($post) ? view('blog.show', ['post' => $post]) : $this->refuse($post);
    }
}
