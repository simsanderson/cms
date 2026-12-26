@props(['item'])
<a href="{{ $item->href() }}" @if ($item->new_tab) target="_blank" rel="noopener" @endif @if (url()->current() === $item->href()) aria-current="page" @endif>{{ $item->text() }}</a>
