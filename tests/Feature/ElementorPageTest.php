<?php

use App\Blocks\Blocks;
use App\Services\ElementorPage;

function box(string $id, string $inside, string $class = 'elementor-top-section elementor-section'): string
{
    return "<div class=\"$class elementor-element elementor-element-$id\" data-id=\"$id\"><div class=\"elementor-container\">$inside</div></div>";
}

function widget(string $id, string $type, string $inside, string $more = ''): string
{
    return "<div class=\"elementor-element elementor-element-$id elementor-widget\" data-id=\"$id\" data-widget_type=\"$type.default\" $more><div class=\"elementor-widget-container\">$inside</div></div>";
}

test('a page builder page keeps its layout as blocks that can be edited', function () {
    $column = fn (string $id, string $inside) => box($id, $inside, 'elementor-column elementor-col-50');
    $html = box('aaa1',
        widget('bbb1', 'text-editor', '<p>The Program</p>')
        .widget('bbb2', 'heading', '<h2>Help that<br>works</h2>')
        .widget('bbb3', 'text-editor', '<p>One line under it.</p>')
        .widget('bbb4', 'html', '<div><p>"It changed me."</p><span>A graduate</span><span>Tulsa</span></div>')
    ).box('aaa2',
        $column('ccc1', widget('ddd1', 'icon-box', '<h3>Free</h3><p>No cost.</p>'))
        .$column('ccc2', widget('ddd2', 'icon-box', '<h3>Open</h3><p>Any size.</p>'))
    ).box('aaa3',
        widget('eee1', 'video', '', 'data-settings=\'{"youtube_url":"https://www.youtube.com/watch?v=abcdefghijk"}\'')
        .widget('eee2', 'button', '<a href="/join">Join</a>')
    );
    $css = '.elementor-9 .elementor-element.elementor-element-aaa2:not(.x){background-color:#F4F0EA;}.elementor-9 .elementor-element.elementor-element-bbb2{text-align:center;}';

    $blocks = Blocks::clean((new ElementorPage(fn (string $words) => $words, fn (string $url) => $url, $css))->blocks($html));

    expect(array_column($blocks, 'type'))->toBe(['section', 'section', 'section']);
    [$first, $second, $third] = array_map(fn (array $section) => $section['slots']['content'], $blocks);

    expect($first[0]['props'])->toMatchArray(['eyebrow' => 'The Program', 'text' => 'Help that works', 'intro' => 'One line under it.', 'level' => '1'])
        ->and($first[0]['style']['desktop']['align'])->toBe('center')
        ->and($first[1]['props'])->toBe(['text' => 'It changed me.', 'name' => 'A graduate', 'detail' => 'Tulsa'])
        ->and($blocks[1]['style']['desktop']['background'])->toBe('tint')
        ->and(array_column($second[0]['props']['items'], 'title'))->toBe(['Free', 'Open'])
        ->and(array_column($third, 'type'))->toBe(['video', 'buttons']);
});
