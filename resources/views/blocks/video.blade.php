@if ($embed)<iframe class="video" src="{{ $embed }}" title="{{ $p['title'] ?: __('Video') }}" loading="lazy" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen></iframe>@endif
