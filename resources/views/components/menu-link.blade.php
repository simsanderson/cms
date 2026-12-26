@props(['item'])
@if ($item->url === \App\Models\MenuItem::ACCOUNT && auth()->check())
<form method="post" action="{{ route('logout') }}" class="signout">@csrf<button type="submit">{{ $item->text() }}</button></form>
@else
<a href="{{ $item->href() }}" @if ($item->new_tab) target="_blank" rel="noopener" @endif @if (url()->current() === $item->href()) aria-current="page" @endif>{{ $item->text() }}</a>
@endif
