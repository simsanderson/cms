@if ($image)<p class="lead"><img src="{{ $image->url }}" alt="{{ \App\Support\Own::t($image->alt) }}"></p>@endif
