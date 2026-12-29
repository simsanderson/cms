<?php

namespace App\Blocks;

use App\Models\Form;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Template;
use App\Services\Design;
use App\Services\Theme;
use App\Support\Own;
use App\Support\SermonSection;
use Illuminate\Pagination\Paginator;

/**
 * One layout for each kind of page: a list of blocks, some of which stand for the page's own
 * parts. A site changes its own copy; the built-in one stays here.
 */
class Templates
{
    public const TYPES = ['home', 'page', 'post', 'blog', 'shop', 'product', 'cart', 'checkout', 'order', 'register', 'account', 'course', 'search', 'form', 'missing', 'header', 'footer', 'event', 'sermon', 'writer', 'lesson', 'library', 'section', 'byline'];

    /** A kind that is laid out as another is, until it is given its own. */
    private const LIKE = ['home' => 'page', 'event' => 'page', 'sermon' => 'page', 'writer' => 'page', 'lesson' => 'course', 'library' => 'course'];

    /** The block a type cannot do without, or the page would have nothing to say. */
    private const NEEDS = ['home' => 'page-content', 'page' => 'page-content', 'post' => 'page-content', 'form' => 'page-content', 'blog' => 'post-list', 'shop' => 'product-list', 'product' => 'page-content', 'cart' => 'page-content', 'checkout' => 'page-content', 'order' => 'page-content', 'register' => 'page-content', 'account' => 'page-content', 'course' => 'page-content', 'search' => 'search-results', 'event' => 'page-content', 'sermon' => 'page-content', 'writer' => 'page-content', 'lesson' => 'page-content', 'library' => 'page-content', 'section' => 'post-list', 'byline' => 'post-list'];

    /** @return array<string, string> */
    public static function labels(): array
    {
        return [
            'home' => __('Home page'), 'page' => __('Pages'), 'post' => __('Posts'), 'blog' => __('Blog'), 'shop' => __('Shop'), 'product' => __('Product pages'),
            'cart' => __('Cart'), 'checkout' => __('Check out'), 'order' => __('Order pages'), 'register' => __('Sign-up pages'), 'account' => __('My account'), 'course' => __('Course pages'),
            'search' => __('Search'), 'form' => __('Form pages'), 'missing' => __('Page not found'),
            'event' => __('Event pages'), 'sermon' => __(':name pages', ['name' => SermonSection::name()]), 'writer' => __('Blog and letter pages'), 'lesson' => __('Lesson pages'), 'library' => __('Video library pages'), 'section' => __('Section pages'), 'byline' => __('Writer pages'),
            'header' => __('Header'), 'footer' => __('Footer'),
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

        // In a preview, what is being looked at stands in for what is saved.
        foreach (Design::overlay() as $piece => $data) {
            if (str_starts_with($piece, 'template:') && array_key_exists('blocks', $data)) {
                $name = substr($piece, strlen('template:'));
                $data['blocks'] === null ? $saved->forget($name) : $saved->put($name, $data['blocks']);
            }
        }

        $own = $saved[$type] ?? (isset(self::LIKE[$type]) ? ($saved[self::LIKE[$type]] ?? null) : null);

        return $own !== null ? Blocks::clean(is_string($own) ? json_decode($own, true) : $own) : self::default($type);
    }

    /** @return list<array<string, mixed>> */
    public static function default(string $type): array
    {
        $block = fn (string $kind, array $props = []) => ['id' => $kind.'-default', 'type' => $kind, 'props' => $props];

        if ($own = ThemeLayouts::template(Theme::name(), $type)) {
            return Blocks::clean($own);
        }

        if (isset(self::LIKE[$type]) && $type !== 'home') {
            return self::default(self::LIKE[$type]);
        }

        if (in_array($type, ['header', 'footer'], true)) {
            return self::layouts($type)[0]['blocks'];
        }

        return Blocks::clean(match ($type) {
            'home', 'page' => [$block('page-title'), $block('page-image'), $block('page-content')],
            'post' => [$block('page-title'), $block('post-date'), $block('page-image'), $block('page-content')],
            'form', 'cart', 'checkout', 'order', 'register', 'account', 'course' => [$block('page-title'), $block('page-content')],
            'blog' => [$block('heading', ['text' => __('Blog')]), $block('post-list')],
            'shop' => [$block('heading', ['text' => __('Shop')]), $block('product-list')],
            'product' => [$block('page-title'), $block('product-pictures'), $block('product-price'), $block('page-content')],
            'section' => [$block('page-title'), $block('post-list')],
            'byline' => [$block('page-title'), $block('page-content'), $block('post-list')],
            'search' => [$block('heading', ['text' => __('Search')]), $block('search-box'), $block('search-results')],
            'missing' => [$block('heading', ['text' => __('Page not found')]), $block('text', ['html' => '<p>'.e(__('The page you asked for is not here. You can search for it.')).'</p>']), $block('search-box')],
        });
    }

    /** Ready-made headers and footers; the first is the built-in one. @return list<array{name: string, description: string, blocks: list<array<string, mixed>>}> */
    public static function layouts(string $type): array
    {
        $block = fn (string $kind, array $more = []) => ['type' => $kind] + $more;
        $row = fn (array $inside, string $align = 'start') => ['type' => 'section', 'slots' => ['content' => $inside], 'style' => ['desktop' => ['align' => $align]]];
        $side = [$block('cart-link'), $block('search-link'), $block('languages'), $block('theme-toggle')];

        $layouts = match ($type) {
            'header' => [
                [__('One line'), __('The name, the menu and the buttons side by side.'),
                    [$block('site-name'), $block('main-menu'), $block('member-number'), $block('header-buttons'), ...$side]],
                [__('Menu underneath'), __('The name and buttons on top, the menu below them.'),
                    [$row([$block('site-name'), $block('member-number'), $block('header-buttons'), ...$side]), $row([$block('main-menu')])]],
                [__('Centred'), __('The name in the middle, the menu centred below it.'),
                    [$row([$block('site-name')], 'center'), $row([$block('main-menu'), $block('member-number'), $block('header-buttons'), ...$side], 'center')]],
            ],
            'footer' => [
                [__('Menu'), __('The footer menu on its own.'), [$block('footer-menu')]],
                [__('Menu and copyright'), __('The footer menu with a copyright line under it.'), [$block('footer-menu'), $block('copyright')]],
                [__('Three columns'), __('Who you are, the menu and how to reach you.'), [
                    ['type' => 'columns', 'props' => ['count' => '3'], 'slots' => [
                        'col1' => [$block('site-name'), $block('text', ['props' => ['html' => '<p>'.e(__('Say in a sentence who you are and who you help.')).'</p>']])],
                        'col2' => [$block('footer-menu')],
                        'col3' => [$block('text', ['props' => ['html' => '<p>'.e(__('Your address')).'</p>']])],
                    ]],
                    $block('copyright'),
                ]],
            ],
            default => [],
        };

        return array_map(fn (array $one) => ['name' => $one[0], 'description' => $one[1], 'blocks' => Blocks::clean($one[2])], $layouts);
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
            'home', 'page', 'event', 'sermon', 'writer' => ['record' => new Page($words)],
            'post' => ['record' => (new Post($words))->forceFill(['published_at' => now()])],
            'form' => ['form' => Form::where('open', true)->first()],
            'blog' => ['posts' => Post::out()->where('audience', 'all')->latest('published_at')->simplePaginate(3)],
            'section', 'byline' => ['posts' => Post::out()->where('audience', 'all')->latest('published_at')->simplePaginate(3), 'part' => ['title' => self::labels()[$type], 'html' => '']],
            'shop' => ['products' => Product::where('published', true)->with(['image', 'variants'])->latest('id')->simplePaginate(3)],
            'product' => ['record' => Product::where('published', true)->latest('id')->first() ?? new Product($words + ['price' => 1000, 'kind' => 'physical'])],
            'search' => ['words' => __('Page title'), 'results' => new Paginator([['title' => __('Page title'), 'url' => '#', 'excerpt' => __('What is written on the page shows here.'), 'date' => null]], 10)],
            'cart', 'checkout', 'order', 'register', 'account', 'course', 'lesson', 'library' => ['part' => ['title' => self::labels()[$type], 'html' => '<p>'.e(__('What the page shows goes here.')).'</p>']],
            default => [],
        };
    }
}
