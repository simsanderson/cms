<?php

use App\Blocks\Blocks;
use App\Blocks\Context;
use App\Blocks\Layouts;
use App\Mail\SiteNotice;
use App\Models\Course;
use App\Models\Form;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\Theme;
use App\Support\Minutes;
use Illuminate\Support\Str;

it('ships themes whose every choice passes the check', function () {
    foreach (array_keys(Theme::themes()) as $name) {
        expect(Theme::problems(Theme::read($name)))->toBe([], $name);

        foreach (array_keys(Theme::styles($name)) as $key) {
            expect(Theme::problems(Theme::style($key, $name)))->toBe([], "$name $key");
        }
    }
});

it('gives public pages the theme as variables, light and dark', function () {
    User::factory()->create();

    $this->get('/offline')->assertOk()
        ->assertSee('--color-accent:#b45309;', false)
        ->assertSee('--color-background:light-dark(#ffffff,#121212);', false)
        ->assertSee('var(--color-background)', false);
});

it('never prints a value that could break out of the style', function () {
    $theme = [
        'color' => ['accent' => ['#b45309', 'red}</style><script>'], 'text' => ['#111111', '#eeeeee'], 'one-only' => ['#111111']],
        'font' => ['body' => 'x;}body{display:none', 'heading' => '"Open Sans", serif'],
        'space' => ['1' => 'url(https://example.test/x)'],
        'nonsense' => ['a' => 'b'],
    ];

    expect(Theme::css($theme))->not->toContain('script')->not->toContain('display:none')->not->toContain('url(')
        ->not->toContain('--color-accent')->toContain('--color-text:#111111;')->toContain('--font-heading:"Open Sans", serif;')
        ->and(Theme::problems($theme))->toBe(['color.accent', 'color.one-only', 'font.body', 'space.1', 'nonsense']);
});

it('keeps the theme readable in light and in dark', function () {
    $light = function (string $hex): float {
        [$r, $g, $b] = array_map(function (string $part) {
            $c = hexdec($part) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1, 6), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    };
    $pairs = [['text', 'background'], ['muted', 'background'], ['link', 'background'], ['text', 'surface'], ['text', 'field'], ['text', 'tint'], ['muted', 'tint'], ['on-accent', 'accent'], ['on-notice', 'notice']];

    foreach (array_keys(Theme::themes()) as $name) {
        foreach (array_keys(Theme::styles($name)) as $key) {
            $color = Theme::style($key, $name)['color'];

            foreach ([0, 1] as $mode) {
                foreach ($pairs as [$front, $back]) {
                    $a = $light($color[$front][$mode]);
                    $b = $light($color[$back][$mode]);

                    expect((max($a, $b) + 0.05) / (min($a, $b) + 0.05))->toBeGreaterThanOrEqual(4.5, "$name $key: $front on $back");
                }
            }
        }
    }
});

it('lets only the owner choose a style, and shows it on the site and in emails', function () {
    $this->actingAs(User::factory()->create(['role' => 'editor']))
        ->post('/admin/settings/look', ['style' => 'ocean', 'design' => []])->assertForbidden();

    $this->actingAs(User::factory()->create(['role' => 'owner']));
    $this->post('/admin/settings/look', ['style' => 'nonsense', 'design' => []])->assertSessionHasErrors('style');
    $this->post('/admin/settings/look', ['style' => 'ocean', 'design' => []])->assertSessionHasNoErrors();

    $this->get('/offline')->assertSee('--color-accent:#1d4ed8;', false);
    $this->get('/app-manifest')->assertJsonPath('theme_color', '#1d4ed8');

    $mail = (new SiteNotice('Hello', 'Words', url('/')))->render();
    expect($mail)->toContain('#1d4ed8')->not->toContain('#b45309')->not->toContain('$accent');
});

it('falls back to the theme\'s own look when the chosen style is gone', function () {
    Setting::saveGroup('appearance', ['style' => 'removed-since']);

    expect(Theme::chosen())->toBe('plain')->and(Theme::color('accent'))->toBe('#b45309');
});

it('lets the owner wear another theme, with its own layouts and pages', function () {
    $this->actingAs(User::factory()->create(['role' => 'owner']));
    $this->post('/admin/settings/look', ['theme' => 'nonsense', 'style' => 'plain', 'design' => []])->assertSessionHasErrors('theme');

    foreach (array_keys(Theme::themes()) as $name) {
        $this->post('/admin/settings/look', ['theme' => $name, 'style' => 'plain', 'design' => []])->assertSessionHasNoErrors();
        expect(Theme::name())->toBe($name)->and(Layouts::all())->not->toBeEmpty();
        $this->get('/offline')->assertOk()->assertSee('--color-accent:'.Theme::style('plain', $name)['color']['accent'][0].';', false);
    }

    $this->post('/admin/settings/look', ['theme' => 'church', 'style' => 'slate', 'design' => []])->assertSessionHasNoErrors();
    expect(Theme::chosen())->toBe('slate')->and(Layouts::all()[0]['name'])->toBe('Church home page');
});

it('offers set amounts that open the payment form with the amount filled in', function () {
    $form = Form::create(['name' => 'Give', 'slug' => 'give', 'fields' => [['key' => 'name', 'label' => 'Name', 'type' => 'text', 'required' => true]], 'notify' => [], 'open' => true, 'payment' => ['type' => 'choose', 'amount' => '5', 'currency' => 'USD', 'description' => '']]);
    $html = Blocks::render([['type' => 'give', 'props' => ['form' => 'give', 'amounts' => '10, nonsense, 25']]]);

    expect($html)->toContain('/form/give?amount=10')->toContain('/form/give?amount=25')->not->toContain('nonsense');

    User::factory()->create();
    $this->get('/form/give?amount=25')->assertOk()->assertSee('value="25"', false);
    $this->get('/form/give?amount=%22%3E')->assertOk()->assertDontSee('value=""&gt;', false);
});

it('keeps a help line in reach once a number is typed, and offers a call back', function () {
    Form::create(['name' => 'Call me', 'slug' => 'call-me', 'fields' => [['key' => 'phone', 'label' => 'Phone', 'type' => 'text', 'required' => true]], 'notify' => [], 'open' => true]);

    expect(Blocks::render([['type' => 'help', 'props' => ['pin' => 'yes']]]))->toBe('')
        ->and(Blocks::render([['type' => 'help', 'props' => ['pin' => 'yes', 'phone' => '555 0100', 'form' => 'call-me']]]))->toContain('class="callbar" href="tel:5550100"')->toContain('/form/call-me')
        ->and(Blocks::render([['type' => 'help', 'props' => ['phone' => '555 0100']]]))->not->toContain('callbar');
});

it('draws product rows for who is looking, and related ones on a product page', function () {
    $make = fn (string $title, array $more = []) => Product::create($more + ['title' => $title, 'slug' => Str::slug($title), 'kind' => 'physical', 'price' => 1000, 'category' => 'Goods', 'published' => true, 'audience' => 'all']);
    $mug = $make('Mug');
    $make('Tote', ['was_price' => 2000]);
    $make('Secret', ['audience' => 'members']);
    $make('Draft', ['published' => false]);
    $row = fn (string $show) => Blocks::render([['type' => 'products', 'props' => ['show' => $show]]]);

    expect($row('newest'))->toContain('Mug', 'Tote')->not->toContain('Secret')->not->toContain('Draft')
        ->and($row('sale'))->toContain('Tote')->not->toContain('>Mug<')
        ->and($row('category'))->toBe('')
        ->and(Context::with(['record' => $mug], fn () => $row('related')))->toContain('Tote')->not->toContain('>Mug<');

    Setting::saveGroup('appearance', ['theme' => 'store']);
    User::factory()->create();
    $this->get('/shop/mug')->assertOk()->assertSee('Tote');
    $this->get('/cart')->assertOk()->assertSee('checkout-steps', false)->assertSee('class="cart-link"', false);
});

it('searches courses, shows them by category and says how long lessons take', function () {
    $make = fn (string $title, array $more = []) => Course::create($more + ['title' => $title, 'slug' => Str::slug($title), 'audience' => 'all', 'published' => true]);
    $make('Small groups', ['category' => 'Leadership'])->lessons()->create(['title' => 'One', 'minutes' => 75, 'published' => true]);
    $make('Family care', ['category' => 'Care']);
    $make('Hidden course', ['category' => 'Secret', 'audience' => 'members']);
    $owner = User::factory()->create(['role' => 'owner']);

    $this->get('/courses?q=groups')->assertSee('Small groups')->assertDontSee('Family care');
    $this->get('/courses?category=Care')->assertSee('Family care')->assertDontSee('Small groups');
    $this->get('/courses')->assertDontSee('Secret');
    expect(Blocks::render([['type' => 'courses', 'props' => []]]))->toContain('Small groups')->not->toContain('Hidden course')
        ->and(Blocks::render([['type' => 'course-search', 'props' => []]]))->toContain('Leadership')->not->toContain('Secret')
        ->and(Minutes::show(75))->toBe('1 h 15 min');

    $this->actingAs($owner)->get('/courses/small-groups')->assertSee('1 h 15 min');
});
