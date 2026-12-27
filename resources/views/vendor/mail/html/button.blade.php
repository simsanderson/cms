@props([
    'url',
    'color' => 'primary',
    'align' => 'left',
])
{{-- The colour sits on the cell, not the link: mail apps that repaint a link leave a patch behind its words. --}}
<table class="action" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="button-cell" bgcolor="{{ \App\Services\Theme::color('accent') }}" align="center">
<a href="{{ $url }}" class="button" target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
