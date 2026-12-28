<?php

namespace App\Blocks;

use App\Services\Theme;

/** Pages ready to be filled in, in the language of whoever is building. */
class Layouts
{
    /** @return list<array{name: string, description: string, blocks: list<array<string, mixed>>}> */
    public static function all(): array
    {
        $help = self::block('help', ['title' => __('Need help now?'), 'text' => __('Call us. Someone will answer.'), 'button' => __('Contact us')]);
        $banner = fn (string $title, string $text, string $button = '') => self::block('hero', compact('title', 'text', 'button'));
        $heading = fn (string $text) => self::block('heading', ['text' => $text]);
        $words = fn (string $text) => self::block('text', ['html' => '<p>'.e($text).'</p>']);
        $questions = self::block('questions', ['title' => __('Questions people ask'), 'items' => [
            ['question' => __('Do I need to sign up first?'), 'answer' => __('No. Come as you are.')],
            ['question' => __('What does it cost?'), 'answer' => __('Nothing.')],
        ]]);

        $layouts = [
            [__('Welcome page'), __('A banner, three ways in, stories and a help line.'), [
                $banner(__('Welcome'), __('Say in a sentence who you are and who you help.'), __('Visit us')),
                self::block('cards', ['title' => __('Ways to begin'), 'items' => [
                    ['title' => __('Come'), 'text' => __('Join us when we meet.')],
                    ['title' => __('Call'), 'text' => __('Talk to someone.')],
                    ['title' => __('Read'), 'text' => __('Start with a story.')],
                ]]),
                self::block('stories', ['title' => __('Stories'), 'items' => [['quote' => __('What someone says about how they were helped.'), 'name' => __('A name')]]]),
                $help,
            ]],
            [__('About us'), __('Who you are, your people and a few numbers.'), [
                $heading(__('About us')),
                $words(__('Tell your story: how it began, and what you hope for.')),
                self::block('team', ['title' => __('Our people'), 'items' => [['name' => __('A name'), 'role' => __('What they do')]]]),
                self::block('numbers', ['items' => [['number' => '10', 'label' => __('years')], ['number' => '100', 'label' => __('people helped')]]]),
            ]],
            [__('Getting help'), __('The path in steps, common questions and a help line.'), [
                $banner(__('You are not alone'), __('There is a way forward, one step at a time.')),
                self::block('steps', ['title' => __('The path'), 'items' => [
                    ['title' => __('Reach out'), 'text' => __('Tell us where you are.')],
                    ['title' => __('Join'), 'text' => __('Meet with others on the same road.')],
                    ['title' => __('Grow'), 'text' => __('Keep going, and help the next one.')],
                ]]),
                $questions,
                $help,
            ]],
            [__('Meetings and contact'), __('When and where you meet, questions, and how to reach you.'), [
                $heading(__('Meetings')),
                self::block('times', ['items' => [['name' => __('Weekly meeting'), 'when' => __('Friday, 7pm')]], 'address' => __('Your address')]),
                $questions,
                $help,
            ]],
        ];

        // The theme's own pages come first.
        $layouts = [...ThemeLayouts::pages(Theme::name()), ...$layouts];

        return array_map(fn (array $one) => ['name' => $one[0], 'description' => $one[1], 'blocks' => Blocks::clean($one[2])], $layouts);
    }

    private static function block(string $type, array $props): array
    {
        return ['type' => $type, 'props' => $props];
    }
}
