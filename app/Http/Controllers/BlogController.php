<?php

namespace App\Http\Controllers;

use App\Models\Post;

class BlogController extends Controller
{
    public function index()
    {
        return view('blog.index', ['posts' => Post::where('published', true)->latest('published_at')->latest('id')->simplePaginate(10)]);
    }

    public function show(string $slug)
    {
        $post = Post::where('slug', $slug)->firstOrFail();

        abort_unless($post->published || auth()->user()?->role->editsContent(), 404);

        return view('blog.show', ['post' => $post]);
    }
}
