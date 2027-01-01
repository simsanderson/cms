<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Models;
use App\Support\SafeAddress;
use App\Support\SermonSection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Throwable;

/** Finds the links a visitor can press, and which of them lead nowhere. */
class LinkCheck
{
    /** What is read for links, each with its edit screen and what it is called. Drafts are not: nobody meets their links. */
    private function places(): iterable
    {
        $kinds = [
            [__('Page'), Models\Page::class, '/admin/pages/%d/edit'], [__('Post'), Models\Post::class, '/admin/posts/%d/edit'],
            [__('Event'), Models\Event::class, '/admin/events/%d/edit'], [__('Product'), Models\Product::class, '/admin/products/%d/edit'],
            [__('Course'), Models\Course::class, '/admin/courses/%d/edit'], [__('Program'), Models\Program::class, '/admin/programs/%d/edit'],
            [SermonSection::name(), Models\Sermon::class, '/admin/sermons/%d/edit'],
        ];

        foreach ($kinds as [$kind, $model, $edit]) {
            foreach ($model::query()->where('published', true)->lazyById(100) as $one) {
                $texts = [(string) $one->body];

                foreach ($one->translations ?? [] as $words) {
                    $texts[] = (string) ($words['body'] ?? '');
                    $texts = [...$texts, ...array_values($words['blocks'] ?? [])];
                }

                yield [$kind.': '.$one->title, sprintf($edit, $one->id), $texts, $one->blocks ?? null];
            }
        }

        foreach (Models\Template::all() as $template) {
            yield [__('Templates'), '/admin/settings?tab=templates', [], $template->blocks];
        }

        foreach (Models\MenuItem::whereNull('page_id')->whereNull('post_id')->get() as $item) {
            yield [__('Menu item').': '.$item->label, '/admin/menus', [], [['props' => ['url' => $item->url]]]];
        }

        foreach (Models\Announcement::whereNotNull('link_url')->get() as $one) {
            yield [__('Announcement'), '/admin/announcements', [], [['props' => ['url' => $one->link_url]]]];
        }
    }

    /**
     * Every address linked to, with where it is linked from.
     *
     * @return array<string, list<array{name: string, edit: string}>>
     */
    public function gather(): array
    {
        $links = [];

        foreach ($this->places() as [$name, $edit, $texts, $blocks]) {
            $found = [];
            Blocks::rewrite($blocks, function (string $value, string $key) use (&$found, &$texts) {
                if (str_contains($value, '<')) {
                    $texts[] = $value;
                } elseif (preg_match('~^(https?://|/)\S*$~i', $value)) {
                    $found[] = $value;
                }

                return $value;
            });

            foreach ($texts as $text) {
                preg_match_all('/\b(?:href|src)\s*=\s*(["\'])(.*?)\1/is', $text, $matches);
                $found = [...$found, ...array_map(fn (string $one) => html_entity_decode($one, ENT_QUOTES | ENT_HTML5), $matches[2])];
            }

            foreach (array_unique(array_map('trim', $found)) as $address) {
                // Mail, telephone and places on the same page are not for checking.
                if (preg_match('~^(https?://|/)~i', $address)) {
                    $links[$address][] = ['name' => $name, 'edit' => $edit];
                }
            }
        }

        return $links;
    }

    /** The path here that an address leads to, or nothing if it is another site's. */
    public function own(string $address): ?string
    {
        if (str_starts_with($address, '//')) {
            $address = 'https:'.$address;
        }

        if (! str_starts_with($address, '/')) {
            $host = fn (string $url) => preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST)));

            if ($host($address) !== $host(url('/'))) {
                return null;
            }
        }

        return trim(rawurldecode((string) parse_url($address, PHP_URL_PATH)), '/');
    }

    /** What is wrong with an address on this site, or nothing. */
    public function here(string $path): ?string
    {
        if ($path === '') {
            return null;
        }

        $parts = explode('/', $path);
        $missing = __('There is nothing at this address.');

        if ($parts[0] === 'uploads') {
            return Storage::disk('uploads')->exists(substr($path, 8)) ? null : __('The file is gone.');
        }

        if ($parts[0] === 'private') {
            return Models\Media::whereKey((int) ($parts[1] ?? 0))->exists() ? null : __('The file is gone.');
        }

        // Addresses that belong to one thing: the thing has to be there, and out.
        $kinds = [
            'blog' => Models\Post::class, 'shop' => Models\Product::class, 'courses' => Models\Course::class, 'programs' => Models\Program::class,
            'events' => Models\Event::class, 'sermons' => Models\Sermon::class, SermonSection::path() => Models\Sermon::class,
            'form' => Models\Form::class, 'blogs' => Models\Blog::class, 'library' => Models\Video::class,
        ];
        $own = ['section', 'by', 'feed', 'signup', 'subscribe', 'subscribed', 'cancel', 'follow'];

        if (count($parts) === 2 && isset($kinds[$parts[0]]) && ! in_array($parts[1], $own, true)) {
            $one = $kinds[$parts[0]]::where('slug', $parts[1])->first();

            return match (true) {
                $one === null => OldAddress::for($path) ? null : $missing,
                array_key_exists('published', $one->getAttributes()) && ! $one->published => __('It is not published.'),
                default => null,
            };
        }

        if (count($parts) === 1 && ! in_array($parts[0], Models\Page::reserved(), true) && ! in_array($parts[0], ['login', 'logout', 'sitemap.xml'], true)) {
            $page = Models\Page::where('slug', $parts[0])->first();

            return match (true) {
                $page?->published => null,
                is_file(public_path($parts[0])) || OldAddress::for($path) !== null => null,
                $page !== null => __('It is not published.'),
                default => $missing,
            };
        }

        return null;
    }

    /**
     * Asks another site whether an address still answers.
     *
     * @return array{state: 'ok'|'broken'|'unsure', why: string}
     */
    public function away(string $address): array
    {
        $address = str_starts_with($address, '//') ? 'https:'.$address : $address;
        $say = fn (string $state, string $why = '') => ['state' => $state, 'why' => $why];

        try {
            // Followed one step at a time, so no step can lead inside this server's network.
            for ($step = 0; $step < 6; $step++) {
                $host = (string) parse_url($address, PHP_URL_HOST);
                $ip = SafeAddress::public($host);

                if (! preg_match('~^https?://~i', $address) || $ip === null) {
                    return gethostbynamel($host) === false && ! filter_var($host, FILTER_VALIDATE_IP)
                        ? $say('broken', __('That web address does not exist.'))
                        : $say('unsure', __('Could not be checked from here.'));
                }

                $port = parse_url($address, PHP_URL_PORT) ?: (str_starts_with(strtolower($address), 'https') ? 443 : 80);
                $ask = fn () => Http::timeout(8)->connectTimeout(5)
                    ->withUserAgent('Mozilla/5.0 (compatible; LinkCheck)')
                    ->withOptions(['allow_redirects' => false, 'stream' => true, 'curl' => [CURLOPT_RESOLVE => ["$host:$port:$ip"]]]);
                $response = $ask()->head($address);

                // Some sites answer only a full request.
                if ($response->status() >= 400) {
                    $response = $ask()->get($address);
                }

                if ($response->redirect() && ($to = $response->header('Location')) !== '') {
                    $address = (string) \GuzzleHttp\Psr7\UriResolver::resolve(new \GuzzleHttp\Psr7\Uri($address), new \GuzzleHttp\Psr7\Uri($to));

                    continue;
                }

                return match (true) {
                    $response->successful() => $say('ok'),
                    in_array($response->status(), [404, 410], true) => $say('broken', __('The page there is gone.')),
                    default => $say('unsure', __('It answered with error :code', ['code' => $response->status()])),
                };
            }

            return $say('unsure', __('Could not be checked from here.'));
        } catch (Throwable) {
            return $say('unsure', __('it did not answer'));
        }
    }
}
