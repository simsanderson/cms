@if ($count > 0 || $always)
    <a class="cart-link" href="{{ url('/cart') }}" title="{{ __('Cart') }}" aria-label="{{ __('Cart') }}: {{ $count }}" @if (request()->is('cart')) aria-current="page" @endif><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="9" cy="20" r="1"/><circle cx="18" cy="20" r="1"/><path d="M2 3h3l2.4 12h11.2L21 7H6"/></svg>@if ($count > 0)<span>{{ $count }}</span>@endif</a>
@endif
