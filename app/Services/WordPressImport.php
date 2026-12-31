<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Models\Byline;
use App\Models\Media;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Section;
use App\Support\Html;
use DOMDocument;
use DOMElement;
use DOMNode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Brings a WordPress site's files, pages and menus here, over the addresses WordPress offers
 * everyone and, signed in with an application password, those it offers its owner. It only reads
 * there. Running it again adds what is new: what is already here is left as it is, unless asked.
 */
class WordPressImport
{
    /** A file already on the old site may be bigger than one uploaded through a browser. */
    private const LARGEST = 209715200;

    /** Pages WordPress and its shop need for themselves; this site has its own. */
    private const THEIRS = ['cart', 'checkout', 'my-account', 'shop', 'wpforms-preview', 'account', 'register', 'login'];

    /** Old addresses of screens that have another address here. */
    private const SCREENS = ['shop' => '/shop', 'product-category' => '/shop', 'product' => '/shop', 'cart' => '/cart', 'checkout' => '/checkout', 'my-account' => '/account', 'events' => '/events'];

    /** WordPress menu places, by the words in their names, and where each goes here. */
    private const PLACES = ['foot' => 'footer', 'main' => 'header', 'primary' => 'header', 'header' => 'header'];

    /** @var array<string, string> an upload's address there, without size or ending, to its address here */
    private array $files = [];

    /** @var array<int, int> their page number to ours */
    private array $pages = [];

    /** @var array<string, int> their page path to our page */
    private array $paths = [];

    /** @var list<string> what could not be brought, for a person to see to */
    public array $left = [];

    /** The day of the first copy, when this is a later one. */
    public ?CarbonImmutable $since = null;

    /** @var list<string> what changed over there since, and was left as it is here */
    public array $changed = [];

    /** @var list<string> what is older than the first copy and not here: left out or removed on purpose */
    public array $leftOut = [];

    private string $site = '';

    private ?string $user = null;

    private ?string $password = null;

    public function __construct(private MediaLibrary $library, private FileAccess $access) {}

    public function from(string $site, ?string $user = null, ?string $password = null): static
    {
        $site = rtrim($site, '/');

        // A password is never sent where it can be read on the way.
        if (! preg_match('~^https://[^/]+~', $site)) {
            throw new RuntimeException(__('Give the address of the old site, starting with https://.'));
        }

        [$this->site, $this->user, $this->password] = [$site, $user, $password];

        return $this;
    }

    /** Whether, on a later copy, something dated so was there for the first one. */
    public function older(?string $date): bool
    {
        return $this->since && $date && CarbonImmutable::parse($date, 'UTC')->lessThan($this->since);
    }

    /** Notes something edited over there since the first copy. */
    public function noteChange(?string $date, string $what): void
    {
        if ($this->since && $date && CarbonImmutable::parse($date, 'UTC')->greaterThan($this->since)) {
            $this->changed[] = $what;
        }
    }

    /** @return array{added: int, had: int} */
    public function media(): array
    {
        $added = $had = 0;

        foreach ($this->all('wp/v2/media?_fields=source_url,alt_text,title') as $one) {
            $address = (string) $one['source_url'];
            $media = Media::withTrashed()->where('source_url', $address)->first();

            if ($media) {
                $had++;
                ImportKeys::first('media', $address);
            } elseif (ImportKeys::get('media', md5($address)) !== null) {
                // Brought once and removed here since.
                $had++;

                continue;
            } elseif ($media = $this->fetch($address, $this->words($one['title']['rendered'] ?? ''), $one['alt_text'] ?? null)) {
                $added++;
                ImportKeys::first('media', $address);
            } else {
                $this->left[] = $address;

                continue;
            }

            $this->files[$this->stem($address)] = $media->url;
        }

        return compact('added', 'had');
    }

    /**
     * @param  list<string>  $only  the pages to bring, by their names in their addresses there; all when empty
     * @return array{added: int, had: int, members: int}
     */
    public function pages(bool $again = false, array $only = []): array
    {
        $added = $had = $members = 0;
        $theirs = $this->all('wp/v2/pages?status=publish&_fields=id,slug,link,title,content,date_gmt,modified_gmt');
        // What a visitor who is not signed in is given, to tell which pages are held back from them.
        $open = $this->user ? collect($this->all('wp/v2/pages?status=publish&_fields=id,content', false))->keyBy('id') : collect();
        $front = $this->user ? (int) $this->get('wp/v2/settings')->json('page_on_front') : 0;
        $made = [];
        $styles = [];

        foreach ($theirs as $one) {
            if (in_array($one['slug'], self::THEIRS, true)) {
                continue;
            }

            $slug = Str::slug($one['slug']) ?: 'page-'.$one['id'];
            $home = $one['id'] === $front;
            $slug = $home ? 'home' : (in_array($slug, Page::reserved(), true) ? "$slug-page" : $slug);
            $known = ImportKeys::get('page', $one['id']);
            $page = $known ? Page::find($known) : Page::where('slug', $slug)->first();
            $this->paths[$this->path((string) $one['link'])] = 0;
            $asked = $only === [] || in_array($one['slug'], $only, true);

            if (! $page && ! $asked) {
                continue;
            }

            if (! $page && ($known || $this->older($one['date_gmt'] ?? null))) {
                $this->leftOut[] = $this->words($one['title']['rendered']);

                continue;
            }

            if ($page) {
                $this->noteChange($one['modified_gmt'] ?? null, $this->words($one['title']['rendered']));
            }

            if ($page && (! $again || ! $asked)) {
                $had++;
            } else {
                $page ??= new Page(['slug' => $slug]);
                $all = mb_strlen($this->words($one['content']['rendered']));
                $seen = $this->user ? mb_strlen($this->words($open[$one['id']]['content']['rendered'] ?? '')) : $all;
                $held = $all > 0 && $seen < $all / 2;
                $page->fill([
                    'title' => Str::limit($this->words($one['title']['rendered']), 200, ''),
                    'published' => true, 'is_home' => $home,
                    'audience' => $held ? 'members' : ($page->audience ?? 'all'),
                ]);
                $page->body = $one['content']['rendered'];
                $page->blocks = null;
                $page->save();
                $added++;
                $members += (int) $held;
            }

            // The old page builder keeps each page's colours and centring in a style sheet of its own.
            if (ElementorPage::made((string) $one['content']['rendered'])) {
                $styles[$page->id] = fn () => $this->style((int) $one['id']);
            }

            ImportKeys::put('page', $one['id'], $page->id);
            $this->pages[$one['id']] = $page->id;
            $this->paths[$this->path((string) $one['link'])] = $page->id;

            if ($asked) {
                $made[] = $page;
            }
        }

        // Once every page has its new address, the links between them can point there.
        foreach ($made as $page) {
            if ($page->wasRecentlyCreated || $again) {
                $this->lay($page, $styles[$page->id] ?? '');
            }
        }

        $this->holdFiles();

        return compact('added', 'had', 'members');
    }

    /**
     * The blog posts: the first category becomes the section and the writer the byline. One already
     * here is left as it is.
     *
     * @return array{added: int, had: int}
     */
    public function posts(): array
    {
        $added = $had = 0;
        $theirs = $this->all('wp/v2/posts?status=publish&_fields=id,slug,title,content,excerpt,date_gmt,modified_gmt,categories,author,featured_media');

        if ($theirs === []) {
            return compact('added', 'had');
        }

        $sections = collect($this->all('wp/v2/categories?_fields=id,name,slug'))->keyBy('id');
        // Not every site names its writers to others.
        $writers = collect(rescue(fn () => $this->all('wp/v2/users?_fields=id,name,slug'), [], false))->keyBy('id');
        // What a visitor who is not signed in is given, to tell which are held back from them.
        $open = $this->user ? collect($this->all('wp/v2/posts?status=publish&_fields=id,content', false))->keyBy('id') : collect();

        foreach ($theirs as $one) {
            $title = Str::limit($this->words($one['title']['rendered']), 200, '');
            $slug = Str::slug($one['slug']) ?: 'post-'.$one['id'];
            $known = ImportKeys::get('post', $one['id']);
            $post = $known ? Post::find($known) : Post::where('slug', $slug)->first();

            if ($post) {
                $this->noteChange($one['modified_gmt'] ?? null, $title);
                ImportKeys::put('post', $one['id'], $post->id);
                $had++;

                continue;
            }

            if ($known || $this->older($one['date_gmt'] ?? null)) {
                $this->leftOut[] = $title;

                continue;
            }

            $all = mb_strlen($this->words($one['content']['rendered']));
            $seen = $this->user ? mb_strlen($this->words($open[$one['id']]['content']['rendered'] ?? '')) : $all;
            $category = collect($one['categories'] ?? [])->map(fn (int $id) => $sections[$id] ?? null)->filter()->first(fn (array $row) => $row['slug'] !== 'uncategorized');
            $writer = $writers[$one['author'] ?? 0] ?? null;
            $picture = ($one['featured_media'] ?? 0)
                ? rescue(fn () => (string) $this->get('wp/v2/media/'.(int) $one['featured_media'].'?_fields=source_url')->json('source_url'), '', false) : '';

            $post = new Post([
                'slug' => $slug, 'title' => $title, 'published' => true,
                'published_at' => CarbonImmutable::parse($one['date_gmt'] ?? 'now', 'UTC'),
                'excerpt' => Str::limit($this->words($one['excerpt']['rendered'] ?? ''), 497) ?: null,
                'audience' => $all > 0 && $seen < $all / 2 ? 'members' : 'all',
                'section_id' => $category ? Section::firstOrCreate(['slug' => Str::slug($category['slug'])], ['name' => $this->words($category['name'])])->id : null,
                'byline_id' => $writer ? Byline::firstOrCreate(['slug' => Str::slug($writer['slug'])], ['name' => $this->words($writer['name'])])->id : null,
                'image_id' => $picture ? $this->picture($picture, $title, null) : null,
            ]);
            $post->body = $one['content']['rendered'];
            $post->save();
            $this->lay($post, ElementorPage::made((string) $one['content']['rendered']) ? fn () => $this->style((int) $one['id']) : '');
            ImportKeys::put('post', $one['id'], $post->id);
            $added++;
        }

        $this->holdFiles();

        return compact('added', 'had');
    }

    /** A builder's page keeps its layout, as blocks; any other keeps its words. */
    private function lay(Page|Post $page, mixed $style): void
    {
        $html = (string) $page->body;

        if (ElementorPage::made($html)) {
            $blocks = Blocks::clean((new ElementorPage($this->tidy(...), $this->here(...), $style ? $style() : ''))->blocks($html));

            if ($blocks !== []) {
                $page->update(['blocks' => $blocks, 'body' => null]);

                return;
            }
        }

        $body = Html::clean($this->tidy($html));

        // The title is shown above the page here, so the same words at its start would be said twice.
        if (preg_match('~^\s*<h[12][^>]*>(.*?)</h[12]>~is', $body, $first) && mb_strtolower($this->words($first[1])) === mb_strtolower($page->title)) {
            $body = ltrim(substr($body, strlen($first[0])));
        }

        $page->update(['body' => $body]);
    }

    private function style(int $number): string
    {
        $response = Http::timeout(60)->withoutRedirecting()->withUserAgent('cms-import')->get($this->site."/wp-content/uploads/elementor/css/post-$number.css");

        return $response->successful() ? $response->body() : '';
    }

    /** @return array<string, int> how many links went into each place */
    public function menus(): array
    {
        if (! $this->user) {
            throw new RuntimeException(__('Menus can be read only with the old site’s user name and application password.'));
        }

        $done = [];

        // The one WordPress shows comes first, so that it wins over an older menu of the same kind.
        $menus = collect($this->all('wp/v2/menus?_fields=id,name,locations'))->sortByDesc(fn (array $menu) => count($menu['locations'] ?? []));

        foreach ($menus as $menu) {
            $name = mb_strtolower($menu['name'].' '.implode(' ', $menu['locations'] ?? []));
            $place = collect(self::PLACES)->first(fn (string $to, string $word) => str_contains($name, $word));

            if ($place === null || isset($done[$place])) {
                continue;
            }

            $items = collect($this->all('wp/v2/menu-items?menus='.$menu['id'].'&_fields=id,title,parent,url,menu_order,object,object_id,target'))->sortBy('menu_order');

            if ($items->isEmpty()) {
                continue;
            }

            MenuItem::where('location', $place)->get()->each->delete();
            $top = [];
            $position = $done[$place] = 0;

            // Here there is one level under a link, so anything deeper joins the link at the top.
            $above = $items->pluck('parent', 'id');
            $root = function (int $id) use ($above) {
                for ($seen = 0; ($above[$id] ?? 0) && $seen < 20; $seen++) {
                    $id = $above[$id];
                }

                return $id;
            };

            foreach ($items->sortBy(fn (array $item) => $item['parent'] ? 1 : 0) as $item) {
                $label = Str::limit($this->words($item['title']['rendered']), 120, '');
                $page = ($item['object'] ?? '') === 'page' ? ($this->pages[$item['object_id']] ?? null) : null;
                $url = $page ? null : $this->link((string) $item['url'], $label);

                if (! $page && is_int($url)) {
                    [$page, $url] = [$url, null];
                }

                if (! $page && ! preg_match(MenuItem::ADDRESS, (string) $url)) {
                    $this->left[] = $menu['name'].': '.$label;

                    continue;
                }

                $saved = MenuItem::create([
                    'location' => $place, 'label' => $label, 'page_id' => $page, 'url' => $url,
                    'parent_id' => $item['parent'] ? ($top[$root($item['id'])] ?? null) : null,
                    'new_tab' => ($item['target'] ?? '') === '_blank', 'position' => $position++, 'audience' => 'all',
                ]);
                $top[$item['id']] = $saved->id;
                $done[$place]++;
            }
        }

        return $done;
    }

    /** A menu address: one of our pages (its number), or an address to keep or change. */
    private function link(string $url, string $label): int|string
    {
        if (preg_match('~wp-login|action=logout|#(login|logout)~i', $url) || preg_match('~^log ?(in|out)$~i', $label)) {
            return MenuItem::ACCOUNT;
        }

        if ($url === '' || $url === '#') {
            return '#';
        }

        if (! $this->ours($url)) {
            return $url;
        }

        $path = $this->path($url);

        return ($this->paths[$path] ?? 0) ?: $this->here($url);
    }

    /** Where an address on the old site is found on this one. */
    private function here(string $url): string
    {
        // A stray quote typed into an old link.
        $url = preg_replace('~(%22|")+$~', '', $url);

        if (str_contains($url, '/wp-content/uploads/') && isset($this->files[$this->stem($url)])) {
            return $this->files[$this->stem($url)];
        }

        // A file that did not come still opens from where it is.
        if (str_contains($url, '/wp-content/')) {
            return $url;
        }

        $path = $this->path($url);
        $first = explode('/', $path)[0];

        if (isset(self::SCREENS[$first])) {
            return self::SCREENS[$first];
        }

        $page = ($this->paths[$path] ?? 0) ? Page::find($this->paths[$path]) : null;
        $anchor = parse_url($url, PHP_URL_FRAGMENT);

        return ($page ? ($page->is_home ? '/' : '/'.$page->slug) : '/'.$path).($anchor ? '#'.$anchor : '');
    }

    private function ours(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        return $host === null ? str_starts_with($url, '/') : preg_replace('~^www\.~', '', $host) === preg_replace('~^www\.~', '', (string) parse_url($this->site, PHP_URL_HOST));
    }

    private function path(string $url): string
    {
        return trim((string) parse_url($url, PHP_URL_PATH), '/');
    }

    /** An upload's address without what WordPress adds for each size it cuts. */
    private function stem(string $url): string
    {
        $path = rawurldecode((string) parse_url($url, PHP_URL_PATH));

        return preg_replace('~(-\d+x\d+|-scaled)?(\.[A-Za-z0-9]+)$~', '$2', $path);
    }

    /**
     * A page as words and pictures: scripts, forms and a page builder's scaffolding are taken out,
     * embedded files become links, and every link and picture points here.
     */
    public function tidy(string $html): string
    {
        $builder = str_contains($html, 'elementor');
        $html = preg_replace('~\[/?[a-z][a-z0-9_-]*(\s[^\]]*)?\]~', '', $html);
        $page = new DOMDocument;
        $before = libxml_use_internal_errors(true);
        $page->loadHTML('<?xml encoding="utf-8"?><div id="cms-import">'.$html.'</div>', LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($before);
        $root = $page->getElementById('cms-import');

        if (! $root) {
            return '';
        }

        $this->walk($root, $builder);
        $out = '';

        foreach ($root->childNodes as $child) {
            $out .= $page->saveHTML($child);
        }

        return trim(preg_replace(['~<p>(\s|&nbsp;|\xC2\xA0)*</p>~u', '~\n\s*\n+~'], ['', "\n"], $out));
    }

    private function walk(DOMElement $parent, bool $builder): void
    {
        foreach (iterator_to_array($parent->childNodes) as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
            }

            if (! $node instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($node->nodeName);

            // A form plugin's whole block: without the form, its labels and choices are only noise.
            if (preg_match('~(^|\s)(gform_wrapper|wpforms-container|wpcf7)(\s|$)~', $node->getAttribute('class'))) {
                $parent->removeChild($node);

                continue;
            }

            if (in_array($tag, ['script', 'style', 'noscript', 'form', 'svg', 'input', 'button', 'select', 'textarea', 'link', 'meta'], true)) {
                $parent->removeChild($node);

                continue;
            }

            if (in_array($tag, ['iframe', 'video', 'audio', 'embed', 'object'], true)) {
                $this->linkInstead($parent, $node);

                continue;
            }

            $this->walk($node, $builder);

            foreach (iterator_to_array($node->attributes) as $attribute) {
                $name = $attribute->nodeName;

                if (str_starts_with($name, 'data-') || in_array($name, ['srcset', 'sizes', 'id', 'loading', 'decoding', 'fetchpriority'], true)
                    || ($builder && in_array($name, ['class', 'style'], true))) {
                    $node->removeAttribute($name);
                }
            }

            foreach (['href', 'src'] as $name) {
                $value = $node->getAttribute($name);

                if ($value !== '' && ! str_starts_with($value, '#') && ! preg_match('~^(mailto:|tel:)~i', $value) && $this->ours($value)) {
                    $node->setAttribute($name, $this->here($value));
                }
            }

            // A builder's boxes hold nothing of their own: what is in them stays, they go.
            if ($builder && in_array($tag, ['div', 'section', 'span', 'article', 'figure', 'header', 'footer', 'main'], true)) {
                while ($node->firstChild) {
                    $parent->insertBefore($node->firstChild, $node);
                }

                $parent->removeChild($node);
            }
        }
    }

    private function linkInstead(DOMNode $parent, DOMElement $node): void
    {
        $source = $node->getAttribute('src') ?: $node->getAttribute('data');

        if ($source === '') {
            $source = $node->getElementsByTagName('source')->item(0)?->getAttribute('src') ?? '';
        }

        // A document viewer names the file it shows in its own address.
        parse_str((string) parse_url($source, PHP_URL_QUERY), $query);
        $source = is_string($query['file'] ?? null) && $query['file'] !== '' ? $query['file'] : $source;

        if (preg_match('~^(https?://|/)~i', $source)) {
            $link = $parent->ownerDocument->createElement('a');
            $link->setAttribute('href', $this->ours($source) ? $this->here($source) : $source);
            $link->textContent = urldecode(basename((string) parse_url($source, PHP_URL_PATH))) ?: $source;
            $holder = $parent->ownerDocument->createElement('p');
            $holder->appendChild($link);
            $parent->insertBefore($holder, $node);
        }

        $parent->removeChild($node);
    }

    /** Documents shown only on pages for members are kept for members here too. */
    private function holdFiles(): void
    {
        $held = $open = '';

        foreach (Page::all()->concat(Post::all()) as $page) {
            $words = $page->body.json_encode($page->blocks, JSON_UNESCAPED_SLASHES);
            $page->audience === 'members' ? $held .= $words : $open .= $words;
        }

        foreach (Media::whereNotNull('source_url')->where('type', 'not like', 'image/%')->where('disk', '!=', 'local')->get() as $media) {
            if (str_contains($held, $media->url) && ! str_contains($open, $media->url)) {
                try {
                    $this->access->set($media, 'members');
                } catch (RuntimeException $e) {
                    report($e);
                    $this->left[] = $media->url;
                }
            }
        }
    }

    /** The library's number for a picture of the old site's, brought now if it is not here. */
    public function picture(string $address, string $title, ?string $alt): ?int
    {
        $media = Media::withTrashed()->where('source_url', $address)->first() ?? $this->fetch($address, $this->words($title), $alt);

        if (! $media) {
            $this->left[] = $address;
        }

        return $media?->id;
    }

    private function fetch(string $address, string $title, ?string $alt): ?Media
    {
        if (! $this->ours($address) || ! str_starts_with($address, 'https://')) {
            return null;
        }

        $temp = tempnam(sys_get_temp_dir(), 'cms');

        try {
            // Straight to disk: a large recording would not fit in a small host's memory.
            $response = Http::timeout(600)->withoutRedirecting()->withUserAgent('cms-import')->sink($temp)->get($address);
            clearstatcache(true, $temp);

            // A test's answer is not written to the file, so it is put there.
            if (filesize($temp) === 0) {
                file_put_contents($temp, $response->body());
                clearstatcache(true, $temp);
            }

            if (! $response->successful() || filesize($temp) > self::LARGEST) {
                return null;
            }

            $file = new UploadedFile($temp, basename(rawurldecode((string) parse_url($address, PHP_URL_PATH))), null, null, true);

            if (! isset(MediaLibrary::TYPES[(string) $file->getMimeType()])) {
                return null;
            }

            $media = $this->library->add($file);
            $media->forceFill(['source_url' => $address, 'title' => Str::limit($title ?: $media->title, 200, ''), 'alt' => $alt ? Str::limit($alt, 200, '') : null])->save();

            return $media;
        } catch (Throwable $e) {
            report($e);

            return null;
        } finally {
            @unlink($temp);
        }
    }

    public function words(string $html): string
    {
        return Str::squish(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5));
    }

    private function http(bool $signedIn): PendingRequest
    {
        $request = Http::timeout(60)->withoutRedirecting()->withUserAgent('cms-import')->acceptJson();

        return $signedIn && $this->user ? $request->withBasicAuth($this->user, (string) $this->password) : $request;
    }

    public function get(string $path, bool $signedIn = true)
    {
        $response = $this->http($signedIn)->get($this->site.'/wp-json/'.$path);

        if (! $response->successful()) {
            throw new RuntimeException(__('The old site did not answer as expected (:status at :path).', ['status' => $response->status(), 'path' => Str::before($path, '?')]));
        }

        return $response;
    }

    /** @return list<array<string, mixed>> every page of a WordPress list */
    public function all(string $path, bool $signedIn = true): array
    {
        $found = [];
        $page = 1;

        do {
            $response = $this->get($path.(str_contains($path, '?') ? '&' : '?').'per_page=100&page='.$page, $signedIn);
            $found = [...$found, ...(array) $response->json()];
        } while ($page++ < (int) $response->header('X-WP-TotalPages'));

        return $found;
    }
}
