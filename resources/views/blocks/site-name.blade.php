<a class="name" href="{{ url('/') }}">@if (filled($p['logo']))<img src="{{ $p['logo'] }}" alt="{{ config('app.name') }}">@else{{ config('app.name') }}@endif</a>
