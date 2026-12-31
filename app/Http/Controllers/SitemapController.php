<?php

namespace App\Http\Controllers;

use App\Models\BlogEntry;
use App\Models\Course;
use App\Models\Event;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Program;
use App\Models\Sermon;
use App\Support\SermonSection;

/** The list of pages a search engine is given: only what a visitor who is not signed in may read. */
class SitemapController extends Controller
{
    public function __invoke()
    {
        $open = fn ($query) => $query->where('published', true)->where('audience', 'all')->orderBy('id')->limit(5000)->get();

        $addresses = collect([[url('/'), null]])
            ->concat($open(Page::where('is_home', false))->map(fn ($one) => [url($one->slug), $one->updated_at]))
            ->concat(Post::out()->where('audience', 'all')->latest('published_at')->limit(20000)->get()->map(fn ($one) => [url('blog/'.$one->slug), $one->updated_at]))
            ->concat(Product::seenBy(null)->where('published', true)->limit(5000)->get()->map(fn ($one) => [url('shop/'.$one->slug), $one->updated_at]))
            ->concat($open(Event::query())->map(fn ($one) => [url('events/'.$one->slug), $one->updated_at]))
            ->concat($open(Course::query())->map(fn ($one) => [url('courses/'.$one->slug), $one->updated_at]))
            ->concat($open(Program::query())->map(fn ($one) => [url('programs/'.$one->slug), $one->updated_at]))
            ->concat(Sermon::where('published', true)->limit(5000)->get()->map(fn ($one) => [SermonSection::url('/'.$one->slug), $one->updated_at]))
            ->concat(BlogEntry::with('blog')->where('published', true)->latest('id')->limit(10000)->get()->map(fn ($one) => [url($one->path()), $one->updated_at]));

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n"
            .$addresses->map(fn (array $one) => '<url><loc>'.e($one[0]).'</loc>'.($one[1] ? '<lastmod>'.$one[1]->toDateString().'</lastmod>' : '').'</url>')->implode("\n")
            ."\n</urlset>\n";

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
