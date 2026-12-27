<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ReadsContent;
use App\Models\Post;
use App\Support\Audience;

class BlogController extends Controller
{
    use ReadsContent;

    public function index()
    {
        $user = auth()->user();
        $audience = new Audience($user);
        $posts = Post::where('published', true)
            // Staff see everything; anyone else only what is for them.
            ->when(! $user?->role->editsContent(), fn ($query) => $query->whereIn('audience', array_values(array_filter(array_keys(Audience::options()), $audience->allows(...)))));

        return view('blog.index', ['posts' => $posts->latest('published_at')->latest('id')->simplePaginate(10)]);
    }

    public function show(string $slug)
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        return $this->mayRead($post) ? view('blog.show', ['post' => $post]) : $this->refuse($post);
    }
}
