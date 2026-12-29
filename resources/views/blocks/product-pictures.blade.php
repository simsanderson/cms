@if ($image)<p class="lead product-picture"><img src="{{ $image->url }}" alt="{{ \App\Support\Own::t($image->alt) }}"></p>@endif
@if ($more->isNotEmpty())
    <ul class="shop-pictures">
        @foreach ($more as $picture)
            <li><a href="{{ $picture->url }}" target="_blank" rel="noopener"><img src="{{ $picture->thumb_url ?? $picture->url }}" alt="{{ \App\Support\Own::t($picture->alt) ?: __('Another picture') }}" loading="lazy"></a></li>
        @endforeach
    </ul>
@endif
