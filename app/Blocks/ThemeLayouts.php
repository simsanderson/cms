<?php

namespace App\Blocks;

/** What each theme lays out for itself: its footer, its home page and the pages it offers. */
class ThemeLayouts
{
    /** A theme's own header, footer or home template, or null to use the usual one. @return ?list<array<string, mixed>> */
    public static function template(string $theme, string $type): ?array
    {
        if ($theme === 'plain') {
            return null;
        }

        return match ($type) {
            // The home page is all sections; a heading saying "Home" above them would spoil it.
            'home' => [self::block('page-content')],
            'footer' => [
                self::block('columns', ['count' => '3'], slots: [
                    'col1' => [self::block('site-name'), self::text(__('Say in a sentence who you are and who you help.'))],
                    'col2' => [self::block('footer-menu')],
                    'col3' => [self::text(__('Your address'))],
                ]),
                self::block('copyright'),
            ],
            default => null,
        };
    }

    /** @return list<array{string, string, list<array<string, mixed>>}> name, what it is, blocks */
    public static function pages(string $theme): array
    {
        return match ($theme) {
            'church' => self::church(),
            default => [],
        };
    }

    private static function church(): array
    {
        return [
            [__('Church home page'), __('A welcome, the next event and service times, latest sermons, three ways in and giving.'), [
                self::banner(__('Welcome home'), __('A church family. Come as you are, and bring your questions.'), __('Plan a visit')),
                self::block('columns', ['count' => '2'], ['background' => 'tint', 'width' => 'wide', 'space' => 'large'], [
                    'col1' => [self::block('events', ['title' => __('Coming up'), 'count' => '1'])],
                    'col2' => [self::block('times', ['title' => __('Join us'), 'items' => [
                        ['name' => __('Sunday school'), 'when' => __('Sunday, 9:45am')],
                        ['name' => __('Worship'), 'when' => __('Sunday, 11am')],
                        ['name' => __('Prayer meeting'), 'when' => __('Wednesday, 7pm')],
                    ], 'address' => __('Your address')])],
                ]),
                self::block('sermons', ['title' => __('Latest sermons'), 'count' => '3'], ['width' => 'wide', 'space' => 'large']),
                self::block('cards', ['title' => __('Where to begin'), 'items' => [
                    ['title' => __('Visit'), 'text' => __('What a Sunday is like, where to park and where the children go.')],
                    ['title' => __('Belong'), 'text' => __('Small groups that meet through the week.')],
                    ['title' => __('Serve'), 'text' => __('Find a place to use what you have been given.')],
                ]], ['width' => 'wide', 'space' => 'large']),
                self::block('give', ['title' => __('Give'), 'text' => __('Thank you for supporting the work.'), 'amounts' => '10, 25, 50, 100'], ['background' => 'tint', 'width' => 'full', 'space' => 'large']),
            ]],
            [__('Plan a visit'), __('Service times, the address, common questions and a place to write.'), [
                self::block('heading', ['text' => __('Plan a visit')]),
                self::block('times', ['title' => __('When we meet'), 'items' => [['name' => __('Worship'), 'when' => __('Sunday, 11am')]], 'address' => __('Your address')]),
                self::block('questions', ['title' => __('Questions people ask'), 'items' => [
                    ['question' => __('What should I wear?'), 'answer' => __('Whatever you are comfortable in.')],
                    ['question' => __('Is there something for children?'), 'answer' => __('Say what there is, and where to take them.')],
                ]]),
                self::block('help', ['title' => __('Have a question?'), 'text' => __('We would be glad to hear from you.'), 'button' => __('Contact us')], ['background' => 'tint']),
            ]],
        ];
    }

    protected static function banner(string $title, string $text, string $button, array $style = ['width' => 'wide']): array
    {
        return self::block('hero', compact('title', 'text', 'button') + ['url' => '#'], $style);
    }

    protected static function text(string $words): array
    {
        return self::block('text', ['html' => '<p>'.e($words).'</p>']);
    }

    /** @return array<string, mixed> */
    protected static function block(string $type, array $props = [], array $style = [], array $slots = []): array
    {
        return ['type' => $type, 'props' => $props] + ($style ? ['style' => ['desktop' => $style]] : []) + ($slots ? ['slots' => $slots] : []);
    }
}
