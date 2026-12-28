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

        // Shows nothing until a number is typed into it; then the number is on every page.
        $help = $theme === 'recovery' && $type === 'footer' ? [self::block('help', ['pin' => 'yes'])] : [];

        if ($theme === 'store' && $own = self::storeTemplate($type)) {
            return $own;
        }

        return match ($type) {
            // The home page is all sections; a heading saying "Home" above them would spoil it.
            'home' => [self::block('page-content')],
            'footer' => [
                ...$help,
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
            'recovery' => self::recovery(),
            'nonprofit' => self::nonprofit(),
            'store' => self::store(),
            'school' => self::school(),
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

    private static function recovery(): array
    {
        $help = self::block('help', ['title' => __('Need help now?'), 'text' => __('Call us. Someone will answer.'), 'button' => __('Contact us'), 'url' => '#'], ['background' => 'accent', 'width' => 'full', 'space' => 'large', 'align' => 'center']);
        $meetings = self::block('times', ['title' => __('Weekly meetings'), 'items' => [
            ['name' => __('Recovery meeting'), 'when' => __('Friday, 7pm')],
            ['name' => __('Family support'), 'when' => __('Tuesday, 6:30pm')],
        ], 'address' => __('Your address')], ['space' => 'large']);
        $team = self::block('team', ['title' => __('Who you will meet'), 'items' => [
            ['name' => __('A name'), 'role' => __('What they do')],
            ['name' => __('A name'), 'role' => __('What they do')],
            ['name' => __('A name'), 'role' => __('What they do')],
        ]], ['width' => 'wide', 'space' => 'large']);

        return [
            [__('Recovery home page'), __('One clear way to start, the journey in steps, programs, meetings, stories and a help line.'), [
                self::banner(__('There is a way out'), __('You do not have to do this alone. Take the first step today.'), __('Start your recovery')),
                self::block('steps', ['title' => __('Your journey'), 'items' => [
                    ['title' => __('Reach out'), 'text' => __('Tell us where you are.')],
                    ['title' => __('Join'), 'text' => __('Meet with others on the same road.')],
                    ['title' => __('Grow'), 'text' => __('Keep going, and help the next one.')],
                ]], ['width' => 'wide', 'space' => 'large']),
                self::block('cards', ['title' => __('Programs'), 'items' => [
                    ['title' => __('For you'), 'text' => __('Weekly meetings and someone to walk with you.')],
                    ['title' => __('For families'), 'text' => __('Support for those who love someone struggling.')],
                    ['title' => __('For leaders'), 'text' => __('Training to start and lead a group.')],
                ]], ['background' => 'tint', 'width' => 'wide', 'space' => 'large']),
                $meetings,
                self::block('stories', ['title' => __('Stories'), 'items' => [['quote' => __('What someone says about how they were helped.'), 'name' => __('A name')]]], ['background' => 'tint', 'space' => 'large']),
                $team,
                $help,
            ]],
            [__('Get a call back'), __('A short form so someone can ring them, with the help line under it.'), [
                self::block('heading', ['text' => __('Get a call back')]),
                self::text(__('Leave your name and number and someone will call you.')),
                self::block('form'),
                $help,
            ]],
            [__('Meetings and questions'), __('When you meet, common questions and a help line.'), [
                self::block('heading', ['text' => __('Meetings')]),
                $meetings,
                self::block('questions', ['title' => __('Questions people ask'), 'items' => [
                    ['question' => __('Do I need to sign up first?'), 'answer' => __('No. Come as you are.')],
                    ['question' => __('What does it cost?'), 'answer' => __('Nothing.')],
                ]]),
                $help,
            ]],
        ];
    }

    private static function nonprofit(): array
    {
        $numbers = self::block('numbers', ['items' => [['number' => '1,200', 'label' => __('meals shared')], ['number' => '45', 'label' => __('volunteers')], ['number' => '10', 'label' => __('years')]]], ['background' => 'accent', 'width' => 'full', 'space' => 'large']);
        $stories = self::block('stories', ['title' => __('Stories'), 'items' => [['quote' => __('What someone says about how they were helped.'), 'name' => __('A name')]]], ['space' => 'large']);
        $give = self::block('give', ['title' => __('Give'), 'text' => __('Every gift goes to the work.'), 'amounts' => '25, 50, 100, 250'], ['background' => 'tint', 'width' => 'full', 'space' => 'large']);

        return [
            [__('Nonprofit home page'), __('A full-width banner, three ways in over its edge, numbers, stories and giving.'), [
                self::banner(__('Together we can do this'), __('Say in a sentence what you do and who it helps.'), __('Get involved'), ['width' => 'full', 'space' => 'none']),
                self::block('cards', ['items' => [
                    ['title' => __('Give'), 'text' => __('Your gift keeps the work going.')],
                    ['title' => __('Volunteer'), 'text' => __('Lend your hands and your time.')],
                    ['title' => __('Get help'), 'text' => __('If you need us, start here.')],
                ]], ['width' => 'wide']),
                self::block('heading', ['text' => __('What we have done together')], ['align' => 'center', 'space' => 'medium']),
                $numbers,
                $stories,
                $give,
            ]],
            [__('Get involved'), __('Ways to help, common questions and a place to write.'), [
                self::block('heading', ['text' => __('Get involved')]),
                self::block('steps', ['title' => __('How to start'), 'items' => [
                    ['title' => __('Tell us about you'), 'text' => __('What you like to do and when you are free.')],
                    ['title' => __('Come and see'), 'text' => __('Visit and meet the team.')],
                    ['title' => __('Join in'), 'text' => __('Take your first turn.')],
                ]]),
                self::block('form'),
                self::block('questions', ['title' => __('Questions people ask'), 'items' => [['question' => __('Do I need experience?'), 'answer' => __('No. We will show you.')]]]),
            ]],
            [__('Our impact'), __('Numbers, stories, your people and giving.'), [
                self::block('heading', ['text' => __('Our impact')]),
                self::text(__('Tell your story: how it began, and what you hope for.')),
                $numbers,
                $stories,
                self::block('team', ['title' => __('Our people'), 'items' => [['name' => __('A name'), 'role' => __('What they do')]]], ['width' => 'wide', 'space' => 'large']),
                $give,
            ]],
        ];
    }

    private static function storeTemplate(string $type): ?array
    {
        $block = fn (string $kind, array $props = [], array $style = []) => ['id' => $kind.'-store'] + self::block($kind, $props, $style);

        return match ($type) {
            // One row that wraps: the style sheet puts the menu under the search on a wide screen.
            'header' => [['id' => 'row-store', 'type' => 'section', 'slots' => ['content' => [
                $block('site-name'), $block('search-box'), $block('member-number'), $block('header-buttons'), $block('cart-link'), $block('languages'), $block('theme-toggle'), $block('main-menu'),
            ]]]],
            'product' => [
                $block('page-title'), $block('product-pictures'), $block('product-price'), $block('page-content'),
                $block('products', ['title' => __('You may also like'), 'show' => 'related', 'count' => '4'], ['width' => 'wide', 'space' => 'large']),
            ],
            'cart', 'checkout', 'order' => [$block('checkout-steps'), $block('page-title'), $block('page-content')],
            default => null,
        };
    }

    private static function store(): array
    {
        $trust = self::block('cards', ['items' => [
            ['title' => __('Fast shipping'), 'text' => __('Say how quickly you send orders.')],
            ['title' => __('Safe payment'), 'text' => __('Pay securely by card or PayPal.')],
            ['title' => __('Easy returns'), 'text' => __('Say what happens if something is not right.')],
        ]], ['background' => 'tint', 'width' => 'wide', 'space' => 'medium']);
        $row = fn (string $title, string $show) => self::block('products', ['title' => $title, 'show' => $show, 'count' => '4'], ['width' => 'wide', 'space' => 'large']);

        return [
            [__('Store home page'), __('A banner, new arrivals, a trust strip and what is on sale.'), [
                self::banner(__('Good things, made to last'), __('Say in a sentence what you sell.'), __('Shop now'), ['width' => 'wide'], '/shop'),
                $row(__('New arrivals'), 'newest'),
                $trust,
                $row(__('On sale'), 'sale'),
            ]],
            [__('Shipping and returns'), __('A trust strip and common questions about orders.'), [
                self::block('heading', ['text' => __('Shipping and returns')]),
                $trust,
                self::block('questions', ['title' => __('Questions people ask'), 'items' => [
                    ['question' => __('When will my order arrive?'), 'answer' => __('Say how long shipping takes.')],
                    ['question' => __('Can I return something?'), 'answer' => __('Say what your rule is.')],
                ]]),
            ]],
        ];
    }

    private static function school(): array
    {
        $teach = self::block('hero', ['title' => __('Become an instructor'), 'text' => __('Share what you know. Tell us what you would like to teach.'), 'button' => __('Get in touch'), 'url' => '#'], ['width' => 'wide', 'space' => 'large']);
        $row = fn (string $title, string $show) => self::block('courses', ['title' => $title, 'show' => $show, 'count' => '3'], ['width' => 'wide', 'space' => 'large']);
        $search = self::block('course-search', ['title' => __('What would you like to learn?'), 'text' => __('Courses you can take at your own pace.')], ['background' => 'tint', 'width' => 'full', 'space' => 'huge', 'align' => 'center']);

        return [
            [__('School home page'), __('Course search, popular and new courses, categories, news and an invitation to teach.'), [
                $search,
                $row(__('Popular courses'), 'popular'),
                self::block('steps', ['title' => __('How it works'), 'items' => [
                    ['title' => __('Choose'), 'text' => __('Find a course that fits you.')],
                    ['title' => __('Enroll'), 'text' => __('Sign up and begin the first lesson.')],
                    ['title' => __('Finish'), 'text' => __('Work through it and receive your certificate.')],
                ]], ['width' => 'wide', 'space' => 'large']),
                $row(__('New courses'), 'newest'),
                self::block('posts', ['title' => __('News'), 'count' => '3'], ['width' => 'wide', 'space' => 'large']),
                $teach,
            ]],
            [__('Teach with us'), __('What it means to teach, common questions and a place to write.'), [
                self::block('heading', ['text' => __('Teach with us')]),
                self::text(__('Say who you are looking for and what teaching involves.')),
                self::block('questions', ['title' => __('Questions people ask'), 'items' => [['question' => __('Do I need experience?'), 'answer' => __('Say what you look for in a teacher.')]]]),
                self::block('form'),
            ]],
        ];
    }

    protected static function banner(string $title, string $text, string $button, array $style = ['width' => 'wide'], string $url = '#'): array
    {
        return self::block('hero', compact('title', 'text', 'button', 'url'), $style);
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
