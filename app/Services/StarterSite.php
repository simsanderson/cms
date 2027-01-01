<?php

namespace App\Services;

use App\Blocks\Blocks;
use App\Blocks\Layouts;
use App\Blocks\ThemeLayouts;
use App\Models\Course;
use App\Models\Event;
use App\Models\Form;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\Post;
use App\Models\Product;
use App\Models\Sermon;
use App\Models\User;
use App\Support\Money;
use App\Support\SermonSection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A theme with its pages, menus, forms and a little sample content, to start a site from.
 * It only ever adds. On a site that already has content the pages arrive as drafts, and the
 * menus, home page and lists are left as they are.
 */
class StarterSite
{
    /** @return array<string, array{name: string, description: string}> one for each finished theme */
    public static function all(): array
    {
        return array_diff_key(Theme::themes(), [Theme::BASE => 1]);
    }

    /** Whether nothing has been written here yet. */
    public static function fresh(): bool
    {
        foreach ([Page::class, Post::class, Product::class, Course::class, Event::class, Sermon::class] as $model) {
            if ($model::query()->exists()) {
                return false;
            }
        }

        return true;
    }

    public static function apply(string $key, User $owner): void
    {
        abort_unless(isset(self::all()[$key]), 404);

        DB::transaction(function () use ($key, $owner) {
            $fresh = self::fresh();
            Design::publish('look', ['theme' => $key, 'style' => Theme::BASE]);

            $contact = self::contactForm($key, $owner);
            $give = in_array($key, ['church', 'nonprofit'], true) ? self::giveForm($owner) : null;
            $pages = self::pages($key, $fresh, $contact, $give);

            if ($fresh) {
                self::menus($key, $pages, $give);
                self::samples($key, $owner);
            }
        });
    }

    private static function contactForm(string $key, User $owner): Form
    {
        $back = $key === 'recovery';
        $field = fn (string $name, string $label, string $type, bool $required = true) => compact('name', 'label', 'type', 'required') + ['key' => $name];

        return Form::firstOrCreate(['slug' => $back ? 'call-back' : 'contact'], [
            'name' => $back ? __('Call me back') : __('Contact us'),
            'fields' => $back
                ? [$field('name', __('Your name'), 'text'), $field('phone', __('Phone number'), 'tel'), $field('when', __('A good time to call'), 'text', false)]
                : [$field('name', __('Your name'), 'text'), $field('email', __('Your email'), 'email'), $field('message', __('Message'), 'textarea')],
            'notify' => [$owner->id], 'open' => true,
        ]);
    }

    /** Only where payments are set up: a giving button that cannot take a payment helps nobody. */
    private static function giveForm(User $owner): ?Form
    {
        if (! app(PayPal::class)->configured()) {
            return null;
        }

        return Form::firstOrCreate(['slug' => 'give'], [
            'name' => __('Donate'), 'fields' => [['key' => 'name', 'label' => __('Your name'), 'type' => 'text', 'required' => true]], 'notify' => [$owner->id], 'open' => true,
            'payment' => ['type' => 'choose', 'amount' => '5', 'currency' => Money::currency(), 'description' => ''],
        ]);
    }

    /**
     * The theme's pages with an About and a Contact page. The first is the home page.
     *
     * @return array<string, Page> by the part each plays: home, more, about, contact
     */
    private static function pages(string $key, bool $fresh, Form $contact, ?Form $give): array
    {
        $theirs = ThemeLayouts::pages($key);
        $plan = ['home' => [__('Home'), $theirs[0][2]], 'more' => [$theirs[1][0], $theirs[1][2]]];

        foreach (array_slice($theirs, 2) as $i => $page) {
            $plan["extra$i"] = [$page[0], $page[2]];
        }

        // The About layout every site is offered.
        $plan['about'] = [__('About us'), collect(Layouts::all())->firstWhere('name', __('About us'))['blocks']];
        $plan['contact'] = [__('Contact us'), [
            ['type' => 'form', 'props' => ['form' => $contact->slug]],
        ]];

        $slug = fn (string $title) => Str::slug($title) ?: 'page';
        // Where a banner's button leads: the shop, or the theme's second page.
        $start = $key === 'store' ? '/shop' : '/'.$slug($plan['more'][0]);
        $help = '/'.$slug($plan['contact'][0]);
        $made = [];

        foreach ($plan as $part => [$title, $blocks]) {
            $address = $part === 'home' ? 'home' : $slug($title);

            // A page already at that address is theirs, and stays the only one there.
            if (in_array($address, Page::reserved(), true) || Page::where('slug', $address)->exists()) {
                continue;
            }

            $made[$part] = Page::create([
                'title' => $title, 'slug' => $address, 'published' => $fresh, 'is_home' => $fresh && $part === 'home', 'audience' => 'all',
                'blocks' => Blocks::clean(self::filled($blocks, $start, $help, $contact, $give)),
            ]);
        }

        return $made;
    }

    /** Points the ready-made buttons and forms at what was just made. */
    private static function filled(array $blocks, string $start, string $help, Form $contact, ?Form $give): array
    {
        foreach ($blocks as &$block) {
            $props = $block['props'] ?? [];

            if ($block['type'] === 'form' && blank($props['form'] ?? null)) {
                $props['form'] = $contact->slug;
            }

            if ($block['type'] === 'give') {
                $props['form'] = $give?->slug ?? '';
            }

            if (in_array($block['type'], ['hero', 'help'], true) && in_array($props['url'] ?? '', ['#', ''], true) && filled($props['button'] ?? null)) {
                $props['url'] = $block['type'] === 'help' ? $help : $start;
            }

            if ($block['type'] === 'cards') {
                $to = ['#start' => $start, '#contact' => $help, '#give' => $give ? '/form/'.$give->slug : $help];

                foreach ($props['items'] ?? [] as $i => $item) {
                    if (isset($to[$item['url'] ?? ''])) {
                        $props['items'][$i]['url'] = $to[$item['url']];
                    }
                }
            }

            $block['props'] = $props;

            foreach ($block['slots'] ?? [] as $name => $inside) {
                $block['slots'][$name] = self::filled($inside, $start, $help, $contact, $give);
            }
        }

        return $blocks;
    }

    /** @param  array<string, Page>  $pages */
    private static function menus(string $key, array $pages, ?Form $give): void
    {
        $page = fn (string $part) => isset($pages[$part]) ? ['page_id' => $pages[$part]->id] : null;
        $link = fn (string $label, string $url) => compact('label', 'url');
        $events = $link(__('Events'), '/events');
        $news = $link(__('News'), '/blog');

        $header = [$page('about'), $page('more'), ...match ($key) {
            'church' => [$link(SermonSection::name(), '/'.SermonSection::path()), $events],
            'recovery' => [$events],
            'nonprofit' => [$events, $news],
            'store' => [$link(__('Shop'), '/shop')],
            'school' => [$link(__('Courses'), '/courses'), $news],
        }, $page('contact')];

        $buttons = match (true) {
            $give !== null => [$link(__('Donate'), '/form/'.$give->slug)],
            $key === 'recovery' => [$page('more')],
            default => [],
        };

        foreach (['header' => $header, 'footer' => [$page('about'), $page('contact')], 'buttons' => $buttons] as $location => $items) {
            if (MenuItem::where('location', $location)->exists()) {
                continue;
            }

            foreach (array_values(array_filter($items)) as $position => $item) {
                MenuItem::create($item + ['location' => $location, 'position' => $position, 'audience' => 'all', 'style' => 'solid', 'color' => 'theme', 'new_tab' => false]);
            }
        }
    }

    /** A little to look at, each plainly marked as a sample so none is mistaken for real. */
    private static function samples(string $key, User $owner): void
    {
        $sample = fn (string $title) => __('Sample: :title', ['title' => $title]);
        $words = '<p>'.e(__('This is a sample. Change it or delete it.')).'</p>';
        $slug = fn (string $title, int $n) => 'sample-'.(Str::slug($title) ?: $n);
        $zone = config('app.timezone');

        $event = fn (string $title, int $day, int $hour, ?string $repeats = null) => Event::create([
            'title' => $sample($title), 'slug' => $slug($title, $day), 'body' => $words, 'published' => true, 'audience' => 'all', 'timezone' => $zone,
            'starts_at' => now($zone)->next($day)->setTime($hour, 0)->utc(), 'repeats' => $repeats, 'notify' => [$owner->id],
        ]);
        $post = fn (string $title) => Post::create(['title' => $sample($title), 'slug' => $slug($title, 1), 'body' => $words, 'published' => true, 'published_at' => now(), 'audience' => 'all']);

        match ($key) {
            'church' => [
                $event(__('Church picnic'), 6, 12),
                ...collect([[__('Saved by grace'), 'Ephesians 2:8'], [__('The good shepherd'), 'John 10']])->map(fn (array $one, int $i) => Sermon::create([
                    'title' => $sample($one[0]), 'slug' => $slug($one[0], $i), 'passage' => $one[1], 'preached_on' => now()->previous(0)->subWeeks($i)->toDateString(), 'body' => $words, 'published' => true,
                ])),
            ],
            'recovery' => $event(__('Recovery meeting'), 5, 19, 'weekly'),
            'nonprofit' => [$event(__('Volunteer day'), 6, 9), $post(__('What we did this month'))],
            'store' => collect([[__('Canvas bag'), 1800, 2400], [__('Notebook'), 1200, null], [__('Mug'), 1600, null], [__('Cap'), 2200, null]])->each(fn (array $one, int $i) => Product::create([
                'title' => $sample($one[0]), 'slug' => $slug($one[0], $i), 'kind' => 'physical', 'price' => $one[1], 'was_price' => $one[2], 'category' => __('Goods'), 'body' => $words, 'published' => true, 'audience' => 'all',
            ])),
            'school' => [
                ...collect([[__('Getting started'), __('Basics')], [__('Leading a group'), __('Leadership')], [__('Caring for others'), __('Care')]])->map(function (array $one, int $i) use ($sample, $slug, $words) {
                    $course = Course::create(['title' => $sample($one[0]), 'slug' => $slug($one[0], $i), 'category' => $one[1], 'body' => $words, 'published' => true, 'audience' => 'all']);

                    foreach ([__('Welcome') => 5, __('The first step') => 20] as $title => $minutes) {
                        $course->lessons()->create(['title' => $title, 'body' => $words, 'minutes' => $minutes, 'published' => true, 'position' => $minutes]);
                    }

                    return $course;
                }),
                $post(__('Term begins')),
            ],
        };
    }
}
