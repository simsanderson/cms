@if ($editing)
    <p class="ad-place">{{ __('Ad') }}: {{ $label }}</p>
@elseif ($ad)
    <aside class="promo" aria-label="{{ __('Advertisement') }}">
        <small>{{ __('Advertisement') }}</small>
        <a href="{{ url('ad/'.$ad->id) }}" rel="sponsored noopener" target="_blank"><img src="{{ $ad->image->url }}" alt="{{ $ad->name }}" loading="lazy"></a>
    </aside>
@elseif ($code !== '')
    {{-- The ad network's own code, which only the owner can set. --}}
    <aside class="promo" aria-label="{{ __('Advertisement') }}"><small>{{ __('Advertisement') }}</small>{!! $code !!}</aside>
@endif
