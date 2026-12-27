<?php

use App\Mail\SiteNotice;
use App\Models\Setting;
use App\Models\User;
use App\Services\Theme;

it('ships a theme whose every choice passes the check', function () {
    expect(Theme::problems(Theme::read()))->toBe([]);

    foreach (array_keys(Theme::styles()) as $key) {
        expect(Theme::problems(Theme::style($key)))->toBe([], $key);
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

    foreach (array_keys(Theme::styles()) as $key) {
        $color = Theme::style($key)['color'];

        foreach ([0, 1] as $mode) {
            foreach ($pairs as [$front, $back]) {
                $a = $light($color[$front][$mode]);
                $b = $light($color[$back][$mode]);

                expect((max($a, $b) + 0.05) / (min($a, $b) + 0.05))->toBeGreaterThanOrEqual(4.5, "$key: $front on $back");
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
