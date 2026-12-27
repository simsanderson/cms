<?php

namespace App\Blocks;

use App\Models\Form;
use App\Models\Page;
use App\Models\Post;
use App\Models\Template;
use App\Support\Own;
use Illuminate\Pagination\Paginator;

/**
 * One layout for each kind of page: a list of blocks, some of which stand for the page's own
 * parts. A site changes its own copy; the built-in one stays here.
 */
class Templates
{
    public const TYPES = ['home', 'page', 'post', 'blog', 'search', 'form', 'missing'];

    /** The block a type cannot do without, or the page would have nothing to say. */
    private const NEEDS = ['home' => 'page-content', 'page' => 'page-content', 'post' => 'page-content', 'form' => 'page-content', 'blog' => 'post-list', 'search' => 'search-results'];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'home' => __('Home page'), 'page' => __('Pages'), 'post' => __('Posts'), 'blog' => __('Blog'),
            'search' => __('Search'), 'form' => __('Form pages'), 'missing' => __('Page not found'),
        ];
    }

    public static function needs(string $type): ?string
    {
        return self::NEEDS[$type] ?? null;
    }

    /** @return list<array<string, mixed>> */
    public static function blocks(string $type): array
    {
        $saved = Template::pluck('blocks', 'type');

        // The home page is laid out as other pages are, until it is given its own.
        $own = $saved[$type] ?? ($type === 'home' ? ($saved['page'] ?? null) : null);

        return $own !== null ? Blocks::clean(is_string($own) ? json_decode($own, true) : $own) : self::default($type);
    }

    /** @return list<array<string, mixed>> */
    public static function default(string $type): array
    {
        $block = fn (string $kind, array $props = []) => ['id' => $kind.'-default', 'type' => $kind, 'props' => $props];

        return Blocks::clean(match ($type) {
            'home', 'page' => [$block('page-title'), $block('page-image'), $block('page-content')],
            'post' => [$block('page-title'), $block('post-date'), $block('page-image'), $block('page-content')],
            'form' => [$block('page-title'), $block('page-content')],
            'blog' => [$block('heading', ['text' => __('Blog')]), $block('post-list')],
            'search' => [$block('heading', ['text' => __('Search')]), $block('search-box'), $block('search-results')],
            'missing' => [$block('heading', ['text' => __('Page not found')]), $block('text', ['html' => '<p>'.e(__('The page you asked for is not here. You can search for it.')).'</p>']), $block('search-box')],
        });
    }

    public static function render(string $type, array $context = []): string
    {
        $blocks = self::blocks($type);
        // Words typed into a template are the site's own, translated on the Translations screen.
        $words = array_map(Own::t(...), Blocks::words($blocks));

        return Context::with($context, fn () => Blocks::render($blocks, $words));
    }

    /** Something to lay out while the template is being built. */
    public static function sample(string $type): array
    {
        $words = ['title' => __('Page title'), 'body' => '<p>'.e(__('What is written on the page shows here.')).'</p>'];

        return match ($type) {
            'home', 'page' => ['record' => new Page($words)],
            'post' => ['record' => (new Post($words))->forceFill(['published_at' => now()])],
            'form' => ['form' => Form::where('open', true)->first()],
            'blog' => ['posts' => Post::where('published', true)->where('audience', 'all')->latest('published_at')->simplePaginate(3)],
            'search' => ['words' => __('Page title'), 'results' => new Paginator([['title' => __('Page title'), 'url' => '#', 'excerpt' => __('What is written on the page shows here.'), 'date' => null]], 10)],
            default => [],
        };
    }
}
